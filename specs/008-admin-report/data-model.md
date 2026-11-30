# Data Model: Admin Report

No migration. No new table, column or index. Reads `generations` and `users`.

## Source columns

| Column | Use |
|---|---|
| `generations.status` | filter `succeeded` |
| `generations.completed_at` (timestamptz) | UTC day and range filter |
| `generations.provider_cost_nano` (bigint) | provider cost |
| `generations.charged_cents` (int) | charged |
| `generations.user_id` | per-user grouping |
| `users.name`, `users.email`, `users.anonymized_at` | labels, "Deleted user" |

## Queries (in `App\Reports\AdminReport`)

```sql
-- daily
SELECT (completed_at AT TIME ZONE 'UTC')::date AS day, COUNT(*) AS generations,
       SUM(charged_cents) AS charged_cents, SUM(provider_cost_nano) AS provider_nano
FROM generations
WHERE status = 'succeeded' AND completed_at >= :start AND completed_at < :end_exclusive
GROUP BY day

-- per user
SELECT user_id, COUNT(*), SUM(charged_cents), SUM(provider_cost_nano)
FROM generations WHERE (same filter) GROUP BY user_id
```

PHP then fills empty days with zeros, computes `profit_nano = charged_cents * 10_000_000 - provider_nano`, attaches `reported_nano` and `difference_nano = reported_nano - provider_nano` (both `null` when usage is unavailable), and appends a `total` row (sum of the rows, never a second query).

## Row shapes

```
DayRow:  date (Y-m-d), generations int, charged_cents int, provider_nano int, profit_nano int,
         reported_nano int|null, difference_nano int|null
UserRow: user_id int, label string ("Deleted user" or name), email string|null,
         generations int, charged_cents int, provider_nano int, profit_nano int
```

## Money display

| Value | Display |
|---|---|
| charged | `Charge::formatCents` (`$0.03`) |
| provider cost, profit, reported | `Nanodollars::formatNano` (`0.017760000`) |
| difference | `Nanodollars::formatSigned` (`+0.000000001`, `-0.000000001`) or "match" when 0 |

## Invariants

- Daily total row == per-user total row (tested).
- Sum of daily provider cost == sum of `provider_cost_nano` of succeeded rows completed in the range (tested against a direct SUM).
- Float-free: grep check in tasks.
