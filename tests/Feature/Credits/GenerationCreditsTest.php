<?php

use App\Actions\Fortify\CreateNewUser;
use App\Credits\CreditLedger;
use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Events\GenerationFinalized;
use App\Generations\GenerationStateApplier;
use App\Generations\SubmissionRecorder;
use App\Jobs\SubmitGeneration;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\GenerationSnapshot;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake(['*/pricing' => Http::response(pricingFixture())]);
    Queue::fake();
    Cache::put('catch-up-generations', true, 60);
});

it('registers with exactly one signup dollar', function () {
    $this->post('/register', ['name' => 'New user', 'email' => 'new@example.test', 'password' => 'password', 'password_confirmation' => 'password'])->assertRedirect();
    $user = User::sole();
    expect(app(CreditLedger::class)->available($user))->toBe(100)
        ->and($user->creditEntries()->sole()->request_key)->toBe('signup');
});

it('rolls registration back when credit insertion fails', function () {
    DB::statement("CREATE FUNCTION reject_credit() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'credit rejected'; END $$");
    DB::statement('CREATE TRIGGER reject_credit BEFORE INSERT ON credit_entries FOR EACH ROW EXECUTE FUNCTION reject_credit()');
    expect(fn () => app(CreateNewUser::class)->create(['name' => 'New', 'email' => 'new@example.test', 'password' => 'password', 'password_confirmation' => 'password']))->toThrow(QueryException::class);
    expect(User::count())->toBe(0);
});

it('holds the fresh server estimate and ignores client money', function (int $balance) {
    $user = User::factory()->create();
    app(CreditLedger::class)->topup($user, $balance, 'signup');
    $this->actingAs($user)->postJson('/generations', generationInput() + ['estimate_max_cents' => 1, 'hold' => 1, 'cents' => 1])->assertCreated();
    $generation = Generation::sole();
    expect($generation->estimate_max_cents)->toBe(47)
        ->and($generation->creditEntries()->sole()->cents)->toBe(-47)
        ->and(app(CreditLedger::class)->available($user))->toBe($balance - 47);
    Queue::assertPushed(SubmitGeneration::class, 1);
})->with([100, 47]);

it('blocks unaffordable submits with amounts and a credits link', function (int $balance) {
    $user = User::factory()->create();
    if ($balance > 0) {
        app(CreditLedger::class)->topup($user, $balance, 'signup');
    } elseif ($balance < 0) {
        app(CreditLedger::class)->settle(Generation::factory()->for($user)->succeeded()->create(['charged_cents' => 2]));
    }
    $before = CreditEntry::count();
    $generations = Generation::count();
    $this->actingAs($user)->postJson('/generations', generationInput())->assertUnprocessable()
        ->assertJsonPath('code', 'insufficient_credits')->assertJsonPath('credits_url', url('/credits'))
        ->assertJsonPath('message', 'This generation needs up to $0.47 held, you have '.($balance < 0 ? '-$0.02' : '$0.'.str_pad((string) $balance, 2, '0', STR_PAD_LEFT)).'. Buy credits to continue.');
    expect(Generation::count())->toBe($generations)->and(CreditEntry::count())->toBe($before);
    Queue::assertNothingPushed();
})->with([30, 0, -2]);

it('redirects insufficient Inertia submissions with a credits error', function () {
    $this->actingAs(User::factory()->create())->from('/generate')->post('/generations', generationInput(), ['X-Inertia' => 'true'])
        ->assertRedirect('/generate')->assertSessionHasErrors('credits');
});

it('rolls back the generation and hold together on insert failure', function () {
    $user = User::factory()->create();
    app(CreditLedger::class)->topup($user, 100, 'signup');
    DB::statement("CREATE FUNCTION reject_hold() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN IF NEW.kind = 'hold' THEN RAISE EXCEPTION 'hold rejected'; END IF; RETURN NEW; END $$");
    DB::statement('CREATE TRIGGER reject_hold BEFORE INSERT ON credit_entries FOR EACH ROW EXECUTE FUNCTION reject_hold()');
    $this->withoutExceptionHandling();
    expect(fn () => $this->actingAs($user)->postJson('/generations', generationInput()))->toThrow(QueryException::class);
    expect(Generation::count())->toBe(0)->and(CreditEntry::count())->toBe(1);
    Queue::assertNothingPushed();
});

it('settles inside final transition even when events are suppressed', function (string $status) {
    Event::fake([GenerationFinalized::class]);
    $generation = Generation::factory()->create();
    $ledger = app(CreditLedger::class);
    $ledger->topup($generation->user, 100, 'signup');
    $ledger->hold($generation->user, $generation);
    $applier = app(GenerationStateApplier::class);
    $applier->apply($generation, GenerationSnapshot::fromApi(generationFixture('queued')));
    $applier->apply($generation, GenerationSnapshot::fromApi(generationFixture('processing')));
    expect($applier->apply($generation, GenerationSnapshot::fromApi(generationFixture($status))))->toBeTrue();
    $rows = $generation->creditEntries()->get()->toArray();
    expect($applier->apply($generation, GenerationSnapshot::fromApi(generationFixture($status))))->toBeFalse();
    $applier->apply($generation, GenerationSnapshot::fromApi(generationFixture('processing')));
    $applier->apply($generation, GenerationSnapshot::fromApi(generationFixture($status === 'succeeded' ? 'failed' : 'succeeded')));
    expect($generation->creditEntries()->get()->toArray())->toBe($rows)
        ->and($generation->creditEntries()->where('kind', 'release')->sole()->cents)->toBe(47)
        ->and($ledger->available($generation->user))->toBe($status === 'succeeded' ? 53 : 100);
    Event::assertDispatchedTimes(GenerationFinalized::class, 1);
})->with(['succeeded', 'failed']);

it('releases local rejection and give-up holds through the same transition', function () {
    $generation = Generation::factory()->create();
    app(CreditLedger::class)->hold($generation->user, $generation);
    app(SubmissionRecorder::class)->failSubmission($generation, PixelforgeErrorCode::UnconfirmedSubmit->value, 'Could not confirm.');
    expect(app(CreditLedger::class)->held($generation->user))->toBe(0)
        ->and($generation->creditEntries()->where('kind', 'release')->count())->toBe(1);
});

it('rolls final state back if settlement fails', function () {
    Event::fake([GenerationFinalized::class]);
    $generation = Generation::factory()->create();
    app(CreditLedger::class)->hold($generation->user, $generation);
    DB::statement("CREATE FUNCTION reject_release() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN IF NEW.kind = 'release' THEN RAISE EXCEPTION 'release rejected'; END IF; RETURN NEW; END $$");
    DB::statement('CREATE TRIGGER reject_release BEFORE INSERT ON credit_entries FOR EACH ROW EXECUTE FUNCTION reject_release()');
    expect(fn () => app(GenerationStateApplier::class)->apply($generation, GenerationSnapshot::fromApi(generationFixture('succeeded'))))->toThrow(QueryException::class);
    expect($generation->fresh()->status)->toBe(GenerationStatus::Pending)->and($generation->creditEntries()->count())->toBe(1);
    Event::assertNotDispatched(GenerationFinalized::class);
});
