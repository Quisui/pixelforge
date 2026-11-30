<?php

namespace App\Generations;

use App\Credits\CreditLedger;
use App\Credits\InsufficientCredits;
use App\Enums\Quality;
use App\Enums\Size;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pricing\Estimator;
use App\Pricing\PricingSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateGeneration
{
    public function __construct(private PricingSource $source, private Estimator $estimator, private CreditLedger $ledger) {}

    /** @param array{prompt: string, size: string, quality: string, reference_images?: list<string>} $input */
    public function create(User $user, array $input): Generation
    {
        $pricing = $this->source->get();

        return DB::transaction(function () use ($user, $input, $pricing): Generation {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($owner->generations()->inFlight()->count() >= Generation::MAX_IN_FLIGHT) {
                throw ValidationException::withMessages([
                    'prompt' => 'You already have '.Generation::MAX_IN_FLIGHT.' generations in progress. Wait for one to finish.',
                ]);
            }
            $estimate = $this->estimator->estimate(
                $pricing, $input['prompt'], Size::from($input['size']),
                Quality::from($input['quality']), count($input['reference_images'] ?? []),
            );
            $available = $this->ledger->available($owner);
            if ($available < $estimate->maxCents) {
                throw new InsufficientCredits($estimate->maxCents, $available);
            }
            $generation = new Generation([
                'prompt' => $input['prompt'], 'size' => $input['size'], 'quality' => $input['quality'],
                'reference_images' => $input['reference_images'] ?? [],
            ]);
            $generation->forceFill([
                'user_id' => $owner->id, 'estimate_min_nano' => $estimate->minNano, 'estimate_max_nano' => $estimate->maxNano,
                'estimate_min_cents' => $estimate->minCents, 'estimate_max_cents' => $estimate->maxCents,
            ])->save();
            $this->ledger->hold($owner, $generation);
            SubmitGeneration::dispatch($generation)->afterCommit();

            return $generation->refresh();
        });
    }
}
