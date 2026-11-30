<?php

namespace App\Enums;

enum WebhookEventStatus: string
{
    case Received = 'received';
    case Processed = 'processed';
    case IgnoredStale = 'ignored_stale';
    case UnknownGeneration = 'unknown_generation';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'received',
            self::Processed => 'applied',
            self::IgnoredStale => 'ignored (older)',
            self::UnknownGeneration => 'unknown generation',
            self::Failed => 'failed',
        };
    }
}
