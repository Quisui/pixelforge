<?php

namespace App\Enums;

enum ImageSource: string
{
    case Stored = 'stored';
    case Provider = 'provider';
    case Expired = 'expired';
}
