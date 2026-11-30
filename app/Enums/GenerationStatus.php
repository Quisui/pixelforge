<?php

namespace App\Enums;

enum GenerationStatus: string
{
    case Pending = 'pending';
    case Submitting = 'submitting';
    case Queued = 'queued';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function rank(): int
    {
        return match ($this) {
            self::Pending => 0,
            self::Submitting => 1,
            self::Queued => 2,
            self::Processing => 3,
            self::Succeeded, self::Failed => 4,
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Succeeded, self::Failed], true);
    }

    public function isInFlight(): bool
    {
        return ! $this->isFinal();
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Queued',
            self::Submitting => 'Confirming…',
            default => ucfirst($this->value),
        };
    }
}
