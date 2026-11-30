<?php

namespace App\Webhooks;

use App\Enums\WebhookEventStatus;
use App\Jobs\ApplyWebhookEvent;
use Illuminate\Support\Facades\DB;

final class RecordWebhookEvent
{
    /** @param array{id: string, type: string, data: mixed} $payload */
    public function __invoke(array $payload, int $attempt): bool
    {
        return DB::transaction(function () use ($payload, $attempt): bool {
            $now = now();
            $inserted = DB::table('webhook_events')->insertOrIgnore([
                'event_id' => $payload['id'], 'type' => $payload['type'],
                'payload' => json_encode($payload, JSON_THROW_ON_ERROR), 'status' => WebhookEventStatus::Received->value,
                'attempt' => $attempt, 'received_at' => $now, 'last_received_at' => $now,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($inserted === 0) {
                DB::update('UPDATE webhook_events SET deliveries = deliveries + 1,
                    last_received_at = ?, attempt = greatest(attempt, ?), updated_at = ? WHERE event_id = ?',
                    [$now, $attempt, $now, $payload['id']]);

                return false;
            }
            ApplyWebhookEvent::dispatch($payload['id'])->afterCommit();

            return true;
        });
    }
}
