<?php

namespace App\Pricing;

use App\Money\Charge;
use App\Money\Nanodollars;

final readonly class Estimate
{
    public int $minCents;

    public int $maxCents;

    public function __construct(public int $minNano, public int $maxNano)
    {
        $this->minCents = Charge::chargeCents($minNano);
        $this->maxCents = Charge::chargeCents($maxNano);
    }

    /** @return array<string, array{provider_nano: int, provider: string, charge_cents: int, charge: string}> */
    public function toArray(): array
    {
        return [
            'min' => $this->bound($this->minNano, $this->minCents),
            'max' => $this->bound($this->maxNano, $this->maxCents),
        ];
    }

    /** @return array{provider_nano: int, provider: string, charge_cents: int, charge: string} */
    private function bound(int $nano, int $cents): array
    {
        return [
            'provider_nano' => $nano,
            'provider' => Nanodollars::formatNano($nano),
            'charge_cents' => $cents,
            'charge' => Charge::formatCents($cents),
        ];
    }
}
