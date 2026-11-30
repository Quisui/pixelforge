<?php

namespace App\Reports;

use App\Enums\GenerationStatus;
use App\Models\User;
use App\Money\Charge;
use App\Money\Nanodollars;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type MoneyRow array{generations: int, charged_cents: int, provider_nano: int, profit_nano: int, charged_label: string, provider_label: string, profit_label: string}
 * @phpstan-type DailyRow array{date: string, generations: int, charged_cents: int, provider_nano: int, profit_nano: int, charged_label: string, provider_label: string, profit_label: string, reported_nano: int|null, difference_nano: int|null, reported_label: string|null, difference_label: string|null, comparison: string}
 * @phpstan-type UserRow array{user_id: int, label: string, email: string|null, generations: int, charged_cents: int, provider_nano: int, profit_nano: int, charged_label: string, provider_label: string, profit_label: string}
 * @phpstan-type Report array{daily: array{rows: list<DailyRow>, total: DailyRow}, users: array{rows: list<UserRow>, total: MoneyRow}, usage_available: bool}
 */
final class AdminReport
{
    /**
     * @param  array<string, int>|null  $usage
     * @return Report
     */
    public function build(CarbonImmutable $start, CarbonImmutable $end, ?array $usage): array
    {
        $groups = DB::table('generations')
            ->where('status', GenerationStatus::Succeeded->value)
            ->where('completed_at', '>=', $start->toIso8601String())
            ->where('completed_at', '<', $end->addDay()->toIso8601String())
            ->selectRaw("user_id, (completed_at AT TIME ZONE 'UTC')::date AS day, COUNT(*) AS generations, SUM(charged_cents) AS charged_cents, SUM(provider_cost_nano) AS provider_nano")
            ->groupBy('user_id', 'day')->get();
        $people = User::query()->whereIn('id', $groups->pluck('user_id'))->get(['id', 'name', 'email', 'anonymized_at'])->keyBy('id');
        $daily = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $daily[$day->toDateString()] = $this->zero();
        }
        $users = [];
        $total = $this->zero();
        foreach ($groups as $group) {
            $id = (int) $group->user_id;
            $day = $daily[$group->day];
            $users[$id] ??= $this->zero();
            foreach (['generations', 'charged_cents', 'provider_nano'] as $field) {
                $value = (int) $group->{$field};
                $day[$field] += $value;
                $users[$id][$field] += $value;
                $total[$field] += $value;
            }
            $daily[$group->day] = $day;
        }
        $userRows = [];
        foreach ($users as $id => $money) {
            $user = $people->get($id);
            $userRows[] = [
                'user_id' => $id,
                'label' => $user === null || $user->anonymized_at !== null ? 'Deleted user' : $user->name,
                'email' => $user === null || $user->anonymized_at !== null ? null : $user->email,
                ...$this->money($money),
            ];
        }
        usort($userRows, fn (array $a, array $b): int => ($b['charged_cents'] <=> $a['charged_cents']) ?: ($a['user_id'] <=> $b['user_id']));
        $reportedTotal = 0;
        foreach ($daily as $date => $money) {
            if (! isset($usage[$date])) {
                $reportedTotal = null;
                break;
            }
            $reportedTotal += $usage[$date];
        }
        $rangeMatches = $reportedTotal !== null && $reportedTotal === $total['provider_nano'];
        $dayRows = [];
        foreach ($daily as $date => $money) {
            $dayRows[] = $this->day($date, $money, $usage[$date] ?? null, $rangeMatches);
        }

        return [
            'daily' => ['rows' => $dayRows, 'total' => $this->day('total', $total, $reportedTotal, false)],
            'users' => ['rows' => $userRows, 'total' => $this->money($total)],
            'usage_available' => $reportedTotal !== null,
        ];
    }

    /** @return array{generations: int, charged_cents: int, provider_nano: int} */
    private function zero(): array
    {
        return ['generations' => 0, 'charged_cents' => 0, 'provider_nano' => 0];
    }

    /**
     * @param  array{generations: int, charged_cents: int, provider_nano: int}  $row
     * @return MoneyRow
     */
    private function money(array $row): array
    {
        $profit = $row['charged_cents'] * Charge::NANO_PER_CENT - $row['provider_nano'];

        return [...$row, 'profit_nano' => $profit,
            'charged_label' => Charge::formatCents($row['charged_cents']),
            'provider_label' => Nanodollars::formatNano($row['provider_nano']),
            'profit_label' => Nanodollars::formatNano($profit)];
    }

    /**
     * @param  array{generations: int, charged_cents: int, provider_nano: int}  $money
     * @return DailyRow
     */
    private function day(string $date, array $money, ?int $reported, bool $rangeMatches): array
    {
        $difference = $reported === null ? null : $reported - $money['provider_nano'];

        return ['date' => $date, ...$this->money($money),
            'reported_nano' => $reported, 'difference_nano' => $difference,
            'reported_label' => $reported === null ? null : Nanodollars::formatNano($reported),
            'difference_label' => $difference === null ? null : ($difference > 0 ? '+' : '').Nanodollars::formatNano($difference),
            'comparison' => match (true) {
                $difference === null => 'unavailable',
                $difference === 0 => 'match',
                $rangeMatches => 'possible midnight shift',
                default => 'difference',
            }];
    }
}
