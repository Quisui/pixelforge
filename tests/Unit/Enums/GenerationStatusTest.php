<?php

use App\Enums\GenerationStatus;

it('orders local states and labels pending and unknown outcomes clearly', function (string $value, int $rank, string $label) {
    $status = GenerationStatus::from($value);
    expect($status->rank())->toBe($rank)
        ->and($status->label())->toBe($label)
        ->and($status->isFinal())->toBe($rank === 4)
        ->and($status->isInFlight())->toBe($rank < 4);
})->with([
    ['pending', 0, 'Queued'], ['submitting', 1, 'Confirming…'], ['queued', 2, 'Queued'],
    ['processing', 3, 'Processing'], ['succeeded', 4, 'Succeeded'], ['failed', 4, 'Failed'],
]);
