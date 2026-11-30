<?php

namespace App\Generations;

use App\Credits\CreditLedger;
use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Events\GenerationFinalized;
use App\Models\Generation;
use App\Money\Charge;
use App\Pixelforge\GenerationSnapshot;
use App\Pixelforge\InvalidSnapshot;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerationStateApplier
{
    public function __construct(private CreditLedger $ledger) {}

    public function apply(Generation $generation, GenerationSnapshot $snapshot): bool
    {
        return $this->transition($generation, $snapshot->status, function (Generation $locked) use ($snapshot): void {
            $locked->pixelforge_id ??= $snapshot->id;
            $locked->rates ??= $snapshot->rates;
            $locked->started_at ??= $snapshot->startedAt;
            $locked->image_url = $snapshot->imageUrl;
            $locked->image_url_expires_at = $snapshot->imageUrlExpiresAt;
            $locked->error_code = $snapshot->errorCode;
            $locked->error_message = $snapshot->status === GenerationStatus::Failed
                ? PixelforgeErrorCode::fromResponse($snapshot->errorCode)->userMessage() : null;

            if ($snapshot->status === GenerationStatus::Succeeded) {
                $rates = $locked->ratesObject();
                $usage = $snapshot->usage;
                if ($rates === null || $usage === null) {
                    throw new InvalidSnapshot('Succeeded generation requires usage and frozen rates.');
                }
                if ($snapshot->completedAt === null) {
                    Log::warning('Succeeded generation missing provider completion time.', ['generation_id' => $locked->id]);
                }
                $locked->usage = $usage->toArray();
                $locked->provider_cost_nano = $usage->cost($rates);
                $locked->charged_cents = Charge::chargeCents($locked->provider_cost_nano);
            }
        }, $snapshot->completedAt);
    }

    /** @param Closure(Generation): void $write */
    public function transition(Generation $generation, GenerationStatus $status, Closure $write, ?CarbonImmutable $completedAt = null): bool
    {
        return DB::transaction(function () use ($generation, $status, $write, $completedAt): bool {
            $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);
            if ($status->rank() <= $locked->status->rank()) {
                return false;
            }

            $write($locked);
            $locked->status = $status;
            if ($status->isFinal()) {
                $locked->completed_at ??= $completedAt ?? now();
            }
            if ($status === GenerationStatus::Failed) {
                $locked->provider_cost_nano = 0;
                $locked->charged_cents = 0;
                $locked->usage = null;
            }
            $locked->save();
            if ($status->isFinal()) {
                $this->ledger->settle($locked);
                GenerationFinalized::dispatch($locked);
            }

            return $status->isFinal();
        });
    }
}
