<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Enums\WebhookEventStatus;
use App\Generations\GenerationStateApplier;
use App\Models\Generation;
use App\Models\WebhookEvent;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CatchUpGenerations implements ShouldQueue
{
    use Queueable;

    public static function dispatchThrottled(): void
    {
        try {
            if (Cache::add('catch-up-generations', true, 60)) {
                self::dispatch()->afterCommit();
            }
        } catch (Throwable) {
            Log::warning('Could not queue generation catch-up.');
        }
    }

    public function handle(PixelforgeClient $client, GenerationStateApplier $applier): void
    {
        $deadline = now()->addSeconds(40);
        $query = Generation::query()->where(function (Builder $query): void {
            $query->where(function (Builder $query): void {
                $query->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
                    ->whereNotNull('pixelforge_id')->where('updated_at', '<', now()->subMinutes(2));
            })->orWhere(function (Builder $query): void {
                $query->whereIn('status', [GenerationStatus::Pending, GenerationStatus::Submitting])
                    ->where('updated_at', '<', now()->subMinutes(6));
            });
        })->orderBy('updated_at')->orderBy('id')->limit(25);
        // Resume past attempted rows, then wrap so persistent failures cannot starve later work.
        $cursor = Cache::get('catch-up-generations-cursor');
        $scan = clone $query;
        if (is_array($cursor)) {
            $scan->whereRaw('(updated_at, id) > (?, ?)', [$cursor['updated_at'], $cursor['id']]);
        }
        $generations = $scan->get();
        if ($generations->isEmpty() && $cursor !== null) {
            Cache::forget('catch-up-generations-cursor');
            $generations = $query->get();
        }
        $lastAttempt = null;
        foreach ($generations as $generation) {
            // Leave time for a final 10-second request and event recovery within the 60-second worker limit.
            if (now()->greaterThanOrEqualTo($deadline)) {
                break;
            }
            $lastAttempt = ['updated_at' => $generation->getRawOriginal('updated_at'), 'id' => $generation->id];
            $this->pollRow($generation, $client, $applier);
        }

        if ($lastAttempt !== null) {
            Cache::put('catch-up-generations-cursor', $lastAttempt, 3600);
        }

        $this->recoverEvents();
    }

    private function pollRow(Generation $generation, PixelforgeClient $client, GenerationStateApplier $applier): void
    {
        try {
            if (in_array($generation->status, [GenerationStatus::Pending, GenerationStatus::Submitting], true)) {
                SubmitGeneration::dispatch($generation)->afterCommit();

                return;
            }
            if (Cache::has('pixelforge-poll-cooldown')) {
                return;
            }
            $snapshot = $client->find($generation->pixelforge_id);
            DB::transaction(function () use ($generation, $snapshot, $applier): void {
                $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);
                $before = $locked->status;
                $applier->apply($locked, $snapshot);
                if ($locked->refresh()->status === $before) {
                    return;
                }
                WebhookEvent::query()->create([
                    'event_id' => 'poll_'.$locked->id.'_'.$snapshot->status->value,
                    'type' => 'generation.'.$snapshot->status->value, 'source' => 'poll',
                    'payload' => ['data' => ['object' => ['id' => $snapshot->id, 'status' => $snapshot->status->value]]],
                    'generation_id' => $locked->id, 'status' => WebhookEventStatus::Processed,
                    'received_at' => now(), 'last_received_at' => now(), 'processed_at' => now(),
                ]);
            });
        } catch (PixelforgeRejected $exception) {
            if ($exception->errorCode->isRetryable()) {
                Cache::put('pixelforge-poll-cooldown', true, max(1, $exception->retryAfter));
            }
            Log::warning('Could not reconcile generation.', ['generation_id' => $generation->id]);
        } catch (Throwable) {
            Log::warning('Could not reconcile generation.', ['generation_id' => $generation->id]);
        }
    }

    private function recoverEvents(): void
    {
        $events = WebhookEvent::query()->where('status', WebhookEventStatus::Received)
            ->where('received_at', '<', now()->subMinutes(2))->orderBy('received_at')->orderBy('id')->limit(25)->get();
        foreach ($events as $event) {
            try {
                if ($event->apply_attempts >= ApplyWebhookEvent::MAX_ATTEMPTS) {
                    (new ApplyWebhookEvent($event->event_id))->failed(null);
                } else {
                    ApplyWebhookEvent::dispatch($event->event_id)->afterCommit();
                }
            } catch (Throwable) {
                Log::warning('Could not queue webhook recovery.', ['event_id' => $event->event_id]);
            }
        }
    }
}
