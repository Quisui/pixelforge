<?php

namespace App\Pricing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class PricingSource
{
    public function get(): PricingTable
    {
        try {
            $payload = Cache::remember('pixelforge.pricing', 600, function (): array {
                $response = Http::acceptJson()->timeout(10)->get(
                    rtrim(config()->string('services.pixelforge.base_url'), '/').'/pricing',
                )->throw();
                $payload = $response->json();
                if (! is_array($payload)) {
                    throw new PricingUnavailable('Pricing response must be a JSON object.');
                }

                PricingTable::fromApi($payload);

                return $payload;
            });
        } catch (ConnectionException|RequestException $exception) {
            throw new PricingUnavailable('Could not fetch pricing.', previous: $exception);
        }

        return PricingTable::fromApi($payload);
    }
}
