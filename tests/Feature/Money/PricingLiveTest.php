<?php

use App\Pricing\PricingTable;
use Illuminate\Support\Facades\Http;

it('parses the live public pricing response without authentication', function () {
    $response = Http::acceptJson()->timeout(20)->get('https://pixelforge.promptedit.dev/v1/pricing');

    expect($response->status())->toBe(200)
        ->and(PricingTable::fromApi($response->json()))->toBeInstanceOf(PricingTable::class);
})->group('live');
