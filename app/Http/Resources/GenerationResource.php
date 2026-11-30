<?php

namespace App\Http\Resources;

use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Generations\Receipt;
use App\Models\Generation;
use App\Money\Charge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Generation */
final class GenerationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $image = $this->resource->image($request->user());

        return [
            'id' => $this->id, 'short_id' => substr($this->id, -8),
            'status' => $this->status->value, 'label' => $this->status->label(),
            'is_final' => $this->status->isFinal(), 'is_in_flight' => $this->status->isInFlight(),
            'prompt' => $this->prompt, 'size' => $this->size->value, 'quality' => $this->quality->value,
            'reference_count' => count($this->reference_images),
            'estimate' => ['min_cents' => $this->estimate_min_cents, 'max_cents' => $this->estimate_max_cents,
                'min' => Charge::formatCents($this->estimate_min_cents),
                'max' => Charge::formatCents($this->estimate_max_cents)],
            'charge' => $this->status->isFinal() ? ['cents' => $this->charged_cents, 'formatted' => Charge::formatCents($this->charged_cents ?? 0)] : null,
            'marker' => $this->status === GenerationStatus::Succeeded ? Receipt::marker($this->resource) : null,
            'receipt' => Receipt::fromGeneration($this->resource),
            'image' => ['kind' => $image?->source->value ?? 'none', 'url' => $image?->url],
            'error' => $this->status === GenerationStatus::Failed ? ['code' => $this->error_code, 'message' => PixelforgeErrorCode::fromResponse($this->error_code)->userMessage()] : null,
            'created_at' => $this->created_at->utc()->toIso8601String(), 'completed_at' => $this->completed_at?->utc()->toIso8601String(),
            'events' => WebhookEventResource::collection($this->whenLoaded('webhookEvents', default: collect())),
        ];
    }
}
