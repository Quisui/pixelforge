<?php

namespace App\Models;

use App\Enums\CreditKind;
use Carbon\CarbonImmutable;
use Database\Factories\CreditEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * @property int $id
 * @property int $user_id
 * @property CreditKind $kind
 * @property int $cents
 * @property string|null $generation_id
 * @property string|null $request_key
 * @property CarbonImmutable $created_at
 */
class CreditEntry extends Model
{
    /** @use HasFactory<CreditEntryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Credit entries are append-only.'));
        static::deleting(fn () => throw new LogicException('Credit entries are append-only.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => CreditKind::class, 'cents' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
