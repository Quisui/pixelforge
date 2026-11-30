<?php

namespace App\Enums;

enum CreditPack: int
{
    case Five = 5;
    case Ten = 10;
    case TwentyFive = 25;

    public function cents(): int
    {
        return $this->value * 100;
    }

    public function label(): string
    {
        return '$'.$this->value;
    }
}
