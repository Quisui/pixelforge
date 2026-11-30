<?php

namespace App\Pricing;

use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use Illuminate\Support\Facades\Cache;

final class PricingSource
{
    public function __construct(private PixelforgeClient $client) {}

    public function get(): PricingTable
    {
        try {
            $payload = Cache::remember('pixelforge.pricing', 600, function (): array {
                $payload = $this->client->pricing();
                PricingTable::fromApi($payload);

                return $payload;
            });
        } catch (OutcomeUnknown|PixelforgeRejected $exception) {
            throw new PricingUnavailable('Could not fetch pricing.', previous: $exception);
        }

        return PricingTable::fromApi($payload);
    }
}
