<?php

namespace App\Http\Resources;

use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WebhookEvent */
final class WebhookEventResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->type, 'outcome_label' => $this->status->label(), 'source' => $this->source,
            'deliveries' => $this->deliveries,
            'first_received_at' => $this->received_at->utc()->toIso8601String(),
            'last_received_at' => $this->last_received_at->utc()->toIso8601String(),
        ];
    }
}
