<?php

use App\Enums\GenerationStatus;
use App\Pixelforge\GenerationSnapshot;
use App\Pixelforge\InvalidSnapshot;

it('parses the documented provider shapes', function (string $status) {
    $snapshot = GenerationSnapshot::fromApi(generationFixture($status));
    expect($snapshot->id)->toBe('gen_example')
        ->and($snapshot->status)->toBe(GenerationStatus::from($status))
        ->and($snapshot->rates)->toBe(pricingFixture()['rates']);
    if ($status === 'succeeded') {
        expect($snapshot->usage->text)->toBe(115)->and($snapshot->usage->image)->toBe(1530)
            ->and($snapshot->usage->output)->toBe(6450)->and($snapshot->usage->reasoning)->toBe(8000)
            ->and($snapshot->imageUrl)->toBe('https://example.test/signed.png')
            ->and($snapshot->imageUrlExpiresAt->toIso8601String())->toBe('2026-11-30T12:00:00+00:00')
            ->and($snapshot->completedAt->toIso8601String())->toBe('2026-11-29T12:00:05+00:00');
    } else {
        expect($snapshot->usage)->toBeNull();
    }
    if ($status === 'failed') {
        expect($snapshot->errorCode)->toBe('content_policy_violation')->and($snapshot->errorMessage)->toBe('Rejected by provider.');
    }
})->with(['queued', 'processing', 'succeeded', 'failed']);

it('rejects malformed provider snapshots without guessing', function (array $changes) {
    expect(fn () => GenerationSnapshot::fromApi(array_replace_recursive(generationFixture('succeeded'), $changes)))
        ->toThrow(InvalidSnapshot::class);
})->with([
    [['status' => 'pending']], [['status' => 'bogus']], [['id' => null]], [['id' => '']], [['id' => 23]],
    [['rates' => ['input_text_tokens' => 5]]], [['usage' => ['input_text_tokens' => -1]]],
    [['usage' => ['output_tokens' => '6450']]], [['completed_at' => 'invalid']], [['image_url' => []]],
]);

it('allows absent usage and rates for the applier to validate against frozen rates', function () {
    $snapshot = GenerationSnapshot::fromApi(array_replace(generationFixture('succeeded'), ['rates' => null, 'usage' => null]));
    expect($snapshot->rates)->toBeNull()->and($snapshot->usage)->toBeNull();
});
