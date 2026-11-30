<?php

namespace App\Enums;

enum CreditKind: string
{
    case Topup = 'topup';
    case Hold = 'hold';
    case Release = 'release';
    case Charge = 'charge';
}
