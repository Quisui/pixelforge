# Data Model: Balances and Security

## Table `credit_entries` (append-only)

| Column | Type | Notes |
|---|---|---|
| id | bigint PK | ordering key |
| user_id | foreignId | `restrictOnDelete` |
| kind | varchar(8) | CHECK in (topup, hold, release, charge) |
| cents | integer | signed whole cents |
| generation_id | uuid null | FK `generations.id`, `restrictOnDelete` |
| request_key | varchar(64) null | `signup`, `reviewer`, or a purchase token uuid |
| created_at | timestamptz | no `updated_at` |

CHECKs: `(kind='topup' AND cents>0) OR (kind='hold' AND cents<=0) OR (kind='release' AND cents>=0) OR (kind='charge' AND cents<=0)`; `(kind IN ('hold','release','charge')) = (generation_id IS NOT NULL)`; `kind <> 'topup' OR request_key IS NOT NULL`.

Indexes: `(user_id, id)`; unique partial `(generation_id, kind) WHERE generation_id IS NOT NULL`; unique partial `(user_id, request_key) WHERE request_key IS NOT NULL`.

Balance: `available = SUM(cents) WHERE user_id = ?`. Held: sum of `-cents` of holds whose generation has no release.

## Sign table

| Event | Entries | Net |
|---|---|---|
| signup | topup +100 | +100 |
| submit | hold -max | -max |
| succeeded (charge c) | release +max, charge -c | -c in total |
| failed | release +max | 0 in total |
| buy pack | topup +cents | +cents |

## In-memory

- `CreditPack`: `Five = 5` (500), `Ten = 10` (1000), `TwentyFive = 25` (2500); `cents()`, `label()`.
- `CreditLedger`: `available`, `topup`, `hold`, `settle` (all `insertOrIgnore`).
- `InsufficientCredits(needed, available)` exception rendering 422.
- `GenerationFinalized(Generation)` (new in this spec), listener `SettleCredits` (queued).

## Relationships

`User hasMany CreditEntry`; `Generation hasMany CreditEntry` (at most one per kind). No change to `generations` columns (uses `estimate_max_cents`, `charged_cents`).
