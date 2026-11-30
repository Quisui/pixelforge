<?php

namespace App\Jobs;

use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Generations\GenerationStateApplier;
use App\Generations\SubmissionRecorder;
use App\Models\Generation;
use App\Pixelforge\InvalidSnapshot;
use App\Pixelforge\OutcomeUnknown;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeRejected;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class SubmitGeneration implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const ATTEMPT_LIMIT = 8;

    private const TIMEOUT = 30;

    private const PENDING_RETRY_DELAY = 5;

    private const UNKNOWN_RETRY_DELAY = 30;

    private const MAX_DELAY = 300;

    private const CONFIRMATION_WINDOW_SECONDS = 3600;

    public int $uniqueFor = 400;

    public int $tries = 0;

    public int $timeout = self::TIMEOUT;

    public function __construct(public Generation $generation) {}

    public function retryUntil(): CarbonImmutable
    {
        return $this->generation->created_at->addSeconds(self::CONFIRMATION_WINDOW_SECONDS);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 10, 20, 40, 80, 160, self::MAX_DELAY];
    }

    public function uniqueId(): string
    {
        return $this->generation->id;
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->generation->id))->releaseAfter(5)->expireAfter(60)];
    }

    /**
     * State      | Retryable       | Definitive       | Unknown
     * Pending    | Retry up to cap | Fail at zero     | Confirm by replay
     * Submitting | Replay          | Fail if no work* | Replay until deadline
     * * Policy, validation and daily-limit codes guarantee no work; other codes remain unknown.
     */
    public function handle(PixelforgeClient $client, GenerationStateApplier $applier, SubmissionRecorder $recorder): void
    {
        $this->generation->refresh();
        if (! in_array($this->generation->status, [GenerationStatus::Pending, GenerationStatus::Submitting], true)) {
            return;
        }

        try {
            $applier->apply($this->generation, $client->create($this->generation));
        } catch (PixelforgeRejected $exception) {
            $this->onRejected($exception, $recorder);
        } catch (OutcomeUnknown|InvalidSnapshot) {
            $this->onUnknown($recorder);
        } catch (Throwable $exception) {
            if ($this->generation->status !== GenerationStatus::Submitting) {
                throw $exception;
            }
            $this->onUnknown($recorder);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->generation->refresh();
        if ($this->generation->status === GenerationStatus::Submitting && ! $this->confirmationExpired()) {
            return;
        }
        $this->failUnconfirmed(app(SubmissionRecorder::class));
    }

    private function onRejected(PixelforgeRejected $exception, SubmissionRecorder $recorder): void
    {
        $code = $exception->errorCode;
        if ($code->isRetryable()) {
            if ($this->generation->status === GenerationStatus::Submitting) {
                $this->release($this->delay(self::UNKNOWN_RETRY_DELAY, $this->attempts(), $exception->retryAfter));
            } else {
                $attempt = $recorder->recordPendingRejection($this->generation, self::ATTEMPT_LIMIT, $code->value, $exception->getMessage());
                if ($attempt !== null && $attempt < self::ATTEMPT_LIMIT) {
                    $this->release($this->delay(self::PENDING_RETRY_DELAY, $attempt, $exception->retryAfter));
                }
            }

            return;
        }

        // Pixelforge documents that policy, validation and daily-limit rejections create nothing, including on replay.
        if ($this->generation->status === GenerationStatus::Submitting && ! in_array($code, [
            PixelforgeErrorCode::ContentPolicyViolation, PixelforgeErrorCode::ValidationFailed, PixelforgeErrorCode::DailyLimitExceeded,
        ], true)) {
            $this->onUnknown($recorder);

            return;
        }

        if ($recorder->failSubmission($this->generation, $code->value, $exception->getMessage()) && $code->shouldLog()) {
            Log::error('Pixelforge submission rejected.', ['generation_id' => $this->generation->id, 'code' => $code->value]);
        }
    }

    private function onUnknown(SubmissionRecorder $recorder): void
    {
        $this->generation = $recorder->markSubmitting($this->generation);
        if ($this->generation->status !== GenerationStatus::Submitting) {
            return;
        }
        if ($this->confirmationExpired()) {
            $this->failUnconfirmed($recorder);

            return;
        }

        Log::warning('Pixelforge submission outcome unknown.', ['generation_id' => $this->generation->id]);
        $this->release($this->delay(self::UNKNOWN_RETRY_DELAY, $this->attempts()));
    }

    private function confirmationExpired(): bool
    {
        return now()->greaterThan($this->generation->created_at->copy()->addSeconds(self::CONFIRMATION_WINDOW_SECONDS));
    }

    private function failUnconfirmed(SubmissionRecorder $recorder): void
    {
        if ($recorder->failSubmission($this->generation, PixelforgeErrorCode::UnconfirmedSubmit->value, PixelforgeErrorCode::UnconfirmedSubmit->userMessage())) {
            Log::error('Pixelforge submission unconfirmed.', ['generation_id' => $this->generation->id]);
        }
    }

    private function delay(int $base, int $attempt, int $retryAfter = 0): int
    {
        return min(self::MAX_DELAY, max($retryAfter, $base * 2 ** min(6, max(0, $attempt - 1))));
    }
}
