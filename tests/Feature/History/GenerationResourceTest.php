<?php

use App\Enums\GenerationStatus;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Http\Request;

it('exposes exactly the case-file whitelist for each state', function (GenerationStatus $status) {
    $g = Generation::factory()->{$status->value}()->create();
    if ($status->isFinal()) {
        $g->forceFill(['charged_cents' => $status === GenerationStatus::Failed ? 0 : 47])->save();
    }
    $request = Request::create('/history');
    $request->setUserResolver(fn () => User::findOrFail($g->user_id));
    $data = (new GenerationResource($g))->resolve($request);
    expect(array_keys($data))->toBe(['id', 'short_id', 'status', 'label', 'is_final', 'is_in_flight', 'prompt', 'size', 'quality', 'reference_count', 'estimate', 'charge', 'marker', 'receipt', 'image', 'error', 'created_at', 'completed_at', 'events'])
        ->and($data['label'])->toBe($status->label())->and($data['is_final'])->toBe($status->isFinal());
    if (! $status->isFinal()) {
        expect($data['charge'])->toBeNull()->and($data['marker'])->toBeNull();
    }
    if ($status === GenerationStatus::Failed) {
        expect($data['charge'])->toBe(['cents' => 0, 'formatted' => '$0.00'])->and($data['receipt'])->toBeNull()->and($data['marker'])->toBeNull();
    }
})->with(GenerationStatus::cases());

it('includes the user receipt marker and private image for success', function () {
    $g = Generation::factory()->succeeded()->create(['rates' => pricingFixture()['rates'], 'usage' => generationFixture('succeeded')['usage'], 'image_url' => 'https://images.test/a.png', 'image_url_expires_at' => now()->addDay()]);
    $request = Request::create('/history');
    $request->setUserResolver(fn () => User::findOrFail($g->user_id));
    $data = (new GenerationResource($g))->resolve($request);
    expect($data['receipt']['charged'])->toBe('$0.47')->and($data['receipt']['subtotal'])->toBe('$0.467343750')
        ->and($data['marker'])->toBe(['basis_points' => 10000, 'verdict' => 'within'])
        ->and($data['image'])->toBe(['kind' => 'provider', 'url' => 'https://images.test/a.png']);
});
