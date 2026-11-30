<?php

namespace App\Jobs;

use App\Enums\WebhookEventStatus;
use App\Generations\GenerationStateApplier;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\GenerationSnapshot;
use App\Pixelforge\InvalidSnapshot;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ApplyWebhookEvent implements ShouldQueue
{
    use Queueable;

    // Durable attempts bound recovery across dispatches; tries bounds each queue job.
    public const MAX_ATTEMPTS = 5;

    private const FAILURE_MESSAGE = 'Webhook event could not be applied.';

    public int $tries = 3;

    public function __construct(public string $eventId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(GenerationStateApplier $applier): void
    {
        $error = DB::transaction(function () use ($applier): ?Throwable {
            $event = WebhookEvent::query()->where('event_id', $this->eventId)->lockForUpdate()->first();
            if ($event === null || $event->status !== WebhookEventStatus::Received) {
                return null;
            }
            if ($event->apply_attempts >= self::MAX_ATTEMPTS) {
                $this->failed(null);

                return null;
            }
            $event->apply_attempts++;
            $localId = data_get($event->payload, 'data.object.metadata.local_id');
            $generation = is_string($localId) && Str::isUuid($localId)
                ? Generation::query()->lockForUpdate()->find($localId) : null;
            if ($generation === null) {
                $event->status = WebhookEventStatus::UnknownGeneration;
                $event->processed_at = now();
                $event->save();
                Log::info('Unknown webhook generation.', ['event_id' => $event->event_id]);

                return null;
            }

            // Savepoint rolls back generation writes while the outer transaction keeps the retry count.
            try {
                DB::transaction(function () use ($applier, $generation, $event): void {
                    $object = data_get($event->payload, 'data.object');
                    if (! is_array($object)) {
                        throw new InvalidSnapshot('Invalid webhook generation object.');
                    }
                    $before = $generation->status;
                    $applier->apply($generation, GenerationSnapshot::fromApi($object));
                    $event->generation_id = $generation->id;
                    $event->status = $generation->refresh()->status !== $before
                        ? WebhookEventStatus::Processed : WebhookEventStatus::IgnoredStale;
                    $event->processed_at = now();
                    $event->save();
                });
            } catch (Throwable $exception) {
                $event->refresh();
                $event->apply_attempts++;
                if ($event->apply_attempts >= self::MAX_ATTEMPTS) {
                    $event->status = WebhookEventStatus::Failed;
                    $event->processed_at = now();
                    $event->error = self::FAILURE_MESSAGE;
                }
                $event->save();

                return $exception;
            }

            return null;
        });
        if ($error !== null) {
            throw $error;
        }
    }

    public function failed(?Throwable $exception): void
    {
        WebhookEvent::query()->where('event_id', $this->eventId)->where('status', WebhookEventStatus::Received)
            ->update(['status' => WebhookEventStatus::Failed, 'processed_at' => now(), 'error' => self::FAILURE_MESSAGE]);
    }
}
