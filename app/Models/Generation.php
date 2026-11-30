<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Enums\Quality;
use App\Enums\Size;
use App\Generations\GenerationImage;
use App\Money\Rates;
use Carbon\CarbonImmutable;
use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $pixelforge_id
 * @property GenerationStatus $status
 * @property string $prompt
 * @property Size $size
 * @property Quality $quality
 * @property list<string> $reference_images
 * @property array<string, string>|null $rates
 * @property array<string, int>|null $usage
 * @property int $estimate_min_nano
 * @property int $estimate_max_nano
 * @property int $estimate_min_cents
 * @property int $estimate_max_cents
 * @property int|null $provider_cost_nano
 * @property int|null $charged_cents
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string|null $image_path
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property int $submit_attempts
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
#[Fillable(['prompt', 'size', 'quality', 'reference_images'])]
class Generation extends Model
{
    public const MAX_IN_FLIGHT = 2;

    public const MAX_REFERENCES = 4;

    /** @use HasFactory<GenerationFactory> */
    use HasFactory, HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WebhookEvent, $this> */
    public function webhookEvents(): HasMany
    {
        return $this->hasMany(WebhookEvent::class)->orderBy('received_at')->orderBy('id');
    }

    /** @param Builder<Generation> $query */
    public function scopeInFlight(Builder $query): void
    {
        $query->whereIn('status', array_filter(GenerationStatus::cases(), fn (GenerationStatus $status) => $status->isInFlight()));
    }

    /** @return HasMany<CreditEntry, $this> */
    public function creditEntries(): HasMany
    {
        return $this->hasMany(CreditEntry::class);
    }

    public function image(?User $viewer): ?GenerationImage
    {
        return GenerationImage::for($this, $viewer);
    }

    /** @return array{prompt: string, size: string, quality: string, reference_images: list<string>} */
    public function retryInput(): array
    {
        return ['prompt' => $this->prompt, 'size' => $this->size->value,
            'quality' => $this->quality->value, 'reference_images' => $this->reference_images];
    }

    public function ratesObject(): ?Rates
    {
        return $this->rates === null ? null : Rates::fromApi($this->rates);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class, 'size' => Size::class, 'quality' => Quality::class,
            'reference_images' => 'array', 'rates' => 'array', 'usage' => 'array',
            'provider_cost_nano' => 'integer', 'charged_cents' => 'integer', 'submit_attempts' => 'integer',
            'image_url_expires_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }
}
