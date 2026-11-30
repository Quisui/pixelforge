<?php

namespace App\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use Closure;
use Illuminate\Support\Facades\DB;

final class SubmissionRecorder
{
    public function __construct(private GenerationStateApplier $applier) {}

    public function failSubmission(Generation $generation, string $code, string $message): bool
    {
        return $this->lock($generation, function (Generation $locked) use ($code, $message): bool {
            if ($locked->status->rank() >= GenerationStatus::Queued->rank()) {
                return false;
            }

            return $this->fail($locked, $code, $message);
        });
    }

    public function markSubmitting(Generation $generation): Generation
    {
        return $this->lock($generation, function (Generation $locked): Generation {
            if ($locked->status === GenerationStatus::Pending) {
                $locked->status = GenerationStatus::Submitting;
                $locked->save();
            }

            return $locked;
        });
    }

    public function recordPendingRejection(Generation $generation, int $attemptLimit, string $code, string $message): ?int
    {
        return $this->lock($generation, function (Generation $locked) use ($attemptLimit, $code, $message): ?int {
            if ($locked->status !== GenerationStatus::Pending) {
                return null;
            }
            $locked->submit_attempts++;
            $locked->save();
            if ($locked->submit_attempts >= $attemptLimit) {
                $this->fail($locked, $code, $message);
            }

            return $locked->submit_attempts;
        });
    }

    private function fail(Generation $generation, string $code, string $message): bool
    {
        return $this->applier->transition($generation, GenerationStatus::Failed, function (Generation $locked) use ($code, $message): void {
            $locked->error_code = $code;
            $locked->error_message = $message;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(Generation): T  $write
     * @return T
     */
    private function lock(Generation $generation, Closure $write): mixed
    {
        return DB::transaction(fn () => $write(Generation::query()->lockForUpdate()->findOrFail($generation->id)));
    }
}
