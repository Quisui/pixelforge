<?php

namespace App\Credits;

use App\Enums\CreditKind;
use App\Enums\GenerationStatus;
use App\Models\CreditEntry;
use App\Models\Generation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

final class CreditLedger
{
    public function available(User $user): int
    {
        return (int) $user->creditEntries()->sum('cents');
    }

    public function held(User $user): int
    {
        return -(int) $user->creditEntries()->where('kind', CreditKind::Hold)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('credit_entries as releases')
                ->whereColumn('releases.generation_id', 'credit_entries.generation_id')->where('releases.kind', CreditKind::Release->value))
            ->sum('cents');
    }

    public function topup(User $user, int $cents, string $key): bool
    {
        return $this->append($user->id, CreditKind::Topup, $cents, key: $key);
    }

    public function hold(User $user, Generation $generation): void
    {
        if ($generation->user_id !== $user->id) {
            throw new LogicException('Hold owner must match generation owner.');
        }
        $this->append($user->id, CreditKind::Hold, -$generation->estimate_max_cents, $generation->id);
    }

    public function settle(Generation $generation): void
    {
        if (! $generation->status->isFinal()) {
            throw new LogicException('Only final generations can settle.');
        }
        DB::transaction(function () use ($generation): void {
            $held = $generation->creditEntries()->where('kind', CreditKind::Hold)->first()?->cents;
            if ($held !== null) {
                $this->append($generation->user_id, CreditKind::Release, -$held, $generation->id);
            }
            if ($generation->status === GenerationStatus::Succeeded) {
                if ($generation->charged_cents === null) {
                    throw new LogicException('Succeeded generation requires a charge.');
                }
                $added = $this->append($generation->user_id, CreditKind::Charge, -$generation->charged_cents, $generation->id);
                if ($added && $held !== null && $generation->charged_cents > -$held) {
                    Log::warning('Credit charge exceeds hold.', [
                        'user_id' => $generation->user_id, 'generation_id' => $generation->id,
                        'held_cents' => -$held, 'charged_cents' => $generation->charged_cents,
                    ]);
                }
            }
        });
    }

    private function append(int $userId, CreditKind $kind, int $cents, ?string $generationId = null, ?string $key = null): bool
    {
        return CreditEntry::query()->insertOrIgnore([
            'user_id' => $userId, 'kind' => $kind->value, 'cents' => $cents,
            'generation_id' => $generationId, 'request_key' => $key, 'created_at' => now(),
        ]) === 1;
    }
}
