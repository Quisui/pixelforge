<?php

use App\Generations\GenerationStateApplier;
use App\Generations\SubmissionRecorder;
use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Monolog\Handler\TestHandler;

it('keeps configured secrets out of failures logs and browser props', function (bool $connectionFailure) {
    $key = 'recognisable-private-api-key-006';
    $secret = 'recognisable-private-webhook-secret-006';
    config(['services.pixelforge.api_key' => $key, 'services.pixelforge.webhook_secret' => $secret, 'inertia.ssr.enabled' => false]);
    Http::preventStrayRequests();
    Http::fake(['*/generations' => $connectionFailure ? Http::failedConnection($key.' '.$secret) : Http::response(['error' => ['message' => $key.' '.$secret]], 500)]);
    Queue::fake();
    Cache::put('catch-up-generations', true, 60);
    $handler = new TestHandler;
    Log::getLogger()->pushHandler($handler);
    try {
        $generation = Generation::factory()->create();
        $client = app(PixelforgeClient::class);
        try {
            $client->create($generation);
            test()->fail('A failed provider call must not succeed.');
        } catch (OutcomeUnknown $exception) {
            expect($exception->getMessage())->not->toContain($key, $secret);
        }
        (new SubmitGeneration($generation))->handle($client, app(GenerationStateApplier::class), app(SubmissionRecorder::class));
        $serialized = json_encode($handler->getRecords(), JSON_THROW_ON_ERROR);
        expect($handler->getRecords())->not->toBeEmpty();
        expect($serialized)->not->toContain($key, $secret);
        $creditsResponse = $this->actingAs(User::findOrFail($generation->user_id))->get('/credits')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', function ($user) use ($key, $secret) {
                $data = collect($user)->all();
                expect($data)->not->toHaveKeys(['password', 'remember_token']);
                expect(json_encode($data))->not->toContain($key, $secret);

                return true;
            }));
        expect($creditsResponse->getContent())->not->toContain($key, $secret);
        $response = $this->get('/generate')->assertOk();
        expect($response->getContent())->not->toContain($key, $secret);
        $share = app(HandleInertiaRequests::class)->share(Request::create('/'));
        expect(array_keys($share))->toBe(['errors', 'name', 'auth', 'sidebarOpen']);
    } finally {
        Log::getLogger()->popHandler();
    }
})->with([true, false]);
