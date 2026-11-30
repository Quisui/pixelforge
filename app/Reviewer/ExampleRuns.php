<?php

namespace App\Reviewer;

use App\Credits\InsufficientCredits;
use App\Enums\GenerationStatus;
use App\Enums\PixelforgeErrorCode;
use App\Enums\Quality;
use App\Enums\Size;
use App\Generations\CreateGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pricing\PricingUnavailable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;

final class ExampleRuns
{
    private const KEYWORDS = ['[succeed]', '[fail]', '[duplicate]', '[slow]'];

    public function __construct(private CreateGeneration $creator) {}

    /** @return array{rows: list<array{string, string, string}>, missing: list<string>, reason: ?string} */
    public function submit(User $user, int $timeoutSeconds): array
    {
        $deadline = now()->addSeconds($timeoutSeconds);
        $rows = $missing = [];
        $reason = null;
        foreach (self::KEYWORDS as $keyword) {
            $existing = $user->generations()->where('prompt', 'like', '%'.$keyword.'%')
                ->where(fn (Builder $query) => $query->where('status', '!=', GenerationStatus::Failed)
                    ->orWhereNull('error_code')->orWhere('error_code', '!=', PixelforgeErrorCode::UnconfirmedSubmit->value))->first();
            if ($existing !== null) {
                $rows[] = [$keyword, 'skipped', $existing->id];

                continue;
            }
            while ($reason === null && $user->generations()->inFlight()->count() >= Generation::MAX_IN_FLIGHT) {
                $remaining = now()->diffInSeconds($deadline, false);
                if ($remaining <= 0) {
                    $reason = 'Timed out waiting for an example slot.';
                    break;
                }
                Sleep::for(min(2, $remaining))->seconds();
            }
            if ($reason === null) {
                try {
                    $generation = $this->creator->create($user, [
                        'prompt' => 'A lighthouse on a cliff at dawn, oil painting '.$keyword,
                        'size' => Size::Square->value, 'quality' => Quality::Low->value,
                    ]);
                    $rows[] = [$keyword, $generation->status->label(), $generation->id];

                    continue;
                } catch (InsufficientCredits $exception) {
                    $reason = $exception->getMessage();
                } catch (PricingUnavailable) {
                    $reason = 'Pricing is temporarily unavailable. Try again shortly.';
                } catch (ValidationException) {
                    $reason = 'Generation slots changed. Run the command again.';
                }
            }
            $missing[] = $keyword;
            $rows[] = [$keyword, 'not submitted', '-'];
        }

        return ['rows' => $rows, 'missing' => $missing, 'reason' => $reason];
    }
}
