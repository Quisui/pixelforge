<?php

namespace App\Models;

use App\Enums\WebhookEventStatus;
use Carbon\CarbonImmutable;
use Database\Factories\WebhookEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property string $source
 * @property array<string, mixed> $payload
 * @property string|null $generation_id
 * @property WebhookEventStatus $status
 * @property int $deliveries
 * @property int $attempt
 * @property int $apply_attempts
 * @property string|null $error
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable $last_received_at
 * @property CarbonImmutable|null $processed_at
 * @property-read Generation|null $generation
 */
#[Fillable(['event_id', 'type', 'source', 'payload', 'generation_id', 'status', 'deliveries', 'attempt', 'apply_attempts', 'error', 'received_at', 'last_received_at', 'processed_at'])]
class WebhookEvent extends Model
{
    /** @use HasFactory<WebhookEventFactory> */
    use HasFactory;

    /** @return BelongsTo<Generation, $this> */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array', 'status' => WebhookEventStatus::class,
            'deliveries' => 'integer', 'attempt' => 'integer', 'apply_attempts' => 'integer',
            'received_at' => 'immutable_datetime', 'last_received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }
}
