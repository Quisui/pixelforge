<?php

namespace Database\Factories;

use App\Enums\WebhookEventStatus;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WebhookEvent> */
class WebhookEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_id' => 'evt_'.Str::uuid(), 'type' => 'generation.processing',
            'payload' => ['data' => ['object' => ['id' => 'gen_example', 'status' => 'processing']]],
            'status' => WebhookEventStatus::Received, 'received_at' => now(), 'last_received_at' => now(),
        ];
    }
}
