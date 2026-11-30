<?php

namespace App\Pixelforge;

use App\Enums\PixelforgeErrorCode;
use RuntimeException;

final class PixelforgeRejected extends RuntimeException
{
    public function __construct(public readonly PixelforgeErrorCode $errorCode, public readonly int $retryAfter)
    {
        parent::__construct($errorCode->userMessage());
    }
}
