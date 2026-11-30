# Implementation Plan: Generate (Submit and Settle)

**Branch**: `003-generate` | **Date**: 2026-11-29 | **Spec**: [spec.md](spec.md)

## Summary

One table, one submit endpoint, one queued job, one shared state applier. The job only talks to Pixelforge and decides retry or fail; every state change and every money write goes through `GenerationStateApplier`, which 004 reuses unchanged. No ledger, no webhooks, no UI, no new packages, no interfaces: `Http::fake`, `Queue::fake`, `Event::fake` and the container are the seams.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44 (uses 002 code: enums, `Rates`, `TokenUsage`, `Nanodollars`, `Charge`, `PricingSource`, `Estimator`, `GenerationInputRules`)
**Storage**: PostgreSQL 17; new `generations` table; queue driver is the app default (database in production, sync in tests)
**Testing**: Pest on Postgres, test database `pixelforge_test_003` (run with `DB_DATABASE=pixelforge_test_003`; `phpunit.xml` is not changed in this spec)
**Constraints**: integers for money; status only moves forward; final rows immutable
**Scale/Scope**: about 18 small files, about 70 tests

## Constitution Check

| Principle | Status |
|---|---|
| I Money correctness | Cost from `TokenUsage` with frozen rates, charge from `Charge`; set once in the applier under a row lock; CHECK constraints make "failed = 0" and "final rows are settled" database facts. The unique ledger entry per generation (exactly-once charge) is 006's constraint; this spec guarantees one settlement per row. |
| II Idempotency, forward-only | Idempotency-Key = row uuid on every attempt; applier ranks statuses and ignores final rows. |
| III Resilience | Branch on `error.code`; honour `Retry-After`; unknown outcome stays `submitting`; 1-hour give-up writes $0 and an admin log. |
| IV Test-first | Tasks are test, then code, per story. |
| V Simplicity | No interface for the Pixelforge client (one implementation); one enum replaces an if-chain of codes; no config for constants (cap 8, 1 hour, 2 in flight are class constants). |
| VI Security | Authorization via policy (owner or admin); key only in `Authorization`; nothing secret logged; submit route throttled; mass assignment closed. |
| VII UX clarity | Messages say what happened and what to do; labels unchanged. |
| VIII Theme | N/A. |

No violations. Re-checked after design: unchanged.

## Design

Responsibilities (one reason to change each):

| File | Responsibility |
|---|---|
| `app/Enums/GenerationStatus.php` | cases, `rank()`, `isFinal()`, `isInFlight()`, `label()` (pending shows `queued`, submitting shows `Confirming...`). |
| `app/Enums/PixelforgeErrorCode.php` | documented codes + `Unknown`; `fromResponse(status, code)`, `isRetryable()`, `shouldLog()`, `userMessage()`. The only place that knows what each code means (open/closed: a new code is a new case). |
| `database/migrations/..._create_generations_table.php` | table, FK `restrictOnDelete`, indexes, CHECK constraints (raw `DB::statement`). |
| `app/Models/Generation.php` | uuid key (`HasUuids`), casts (enums, json, dates), `belongsTo(User)`, `scopeInFlight`, `ratesObject()`, no business logic. `$guarded = []` is avoided: explicit `#[Fillable]` of the user-input columns only. |
| `app/Models/User.php` | add `generations()` hasMany. |
| `app/Pixelforge/GenerationSnapshot.php` | `final readonly`; `fromApi(array)` validates shape; fields: id, status, rates, usage (`TokenUsage`), error code and message, image url and expiry, started and completed at. Throws `InvalidSnapshot`. |
| `app/Pixelforge/PixelforgeClient.php` | `create(Generation): GenerationSnapshot`. Builds the request (key, body, 10 s timeout), maps outcomes to `PixelforgeRejected(code, retryAfter)` or `OutcomeUnknown`. No state, no DB writes. |
| `app/Pixelforge/{PixelforgeRejected,OutcomeUnknown,InvalidSnapshot}.php` | small exception classes. |
| `app/Generations/GenerationStateApplier.php` | `apply(Generation, GenerationSnapshot): bool`, `fail(Generation, code, message): bool`, `markSubmitting(Generation)`. One private `transition()` does lock, terminal check, rank check, write, after-commit event. |
| `app/Events/GenerationFinalized.php` | event with the generation; seam for 005 and 006. |
| `app/Generations/CreateGeneration.php` | action: transaction, lock user row, in-flight check, estimate (via `PricingSource` + `Estimator`), insert `pending`, `SubmitGeneration::dispatch(...)->afterCommit()`. Comment marks the 006 hold insertion point. |
| `app/Jobs/SubmitGeneration.php` | the retry policy: guard on status, call client, apply snapshot, branch on the exception; backoff and give-up. |
| `app/Http/Requests/StoreGenerationRequest.php` | uses `GenerationInputRules`; `prompt` exempt from trimming. |
| `app/Http/Controllers/GenerationController.php` | `store` (calls action), `retry` (prefill). Thin. |
| `app/Policies/GenerationPolicy.php` | `view`: owner or admin. |
| `routes/web.php` | `POST /generations` (`auth`, `throttle:generate`), `GET /generations/{generation}/retry` (`auth`, route-model binding by uuid). |
| `bootstrap/app.php` | `trimStrings(except: ['prompt'])`. |
| `app/Providers/AppServiceProvider.php` | `generate` limiter: 10 per minute per user. |
| `database/factories/GenerationFactory.php` | states: `pending`, `submitting`, `queued`, `processing`, `succeeded`, `failed`. |

### Submit flow

1. `StoreGenerationRequest` validates. `GenerationController@store` calls `CreateGeneration`.
2. `CreateGeneration` (DB transaction): `User::lockForUpdate`, count in-flight, reject at 2 with `ValidationException`; get the pricing table (503 on `PricingUnavailable`); `Estimator::estimate(...)`; create row `pending` with `metadata = ['local_id' => id]`; dispatch the job after commit.
3. `SubmitGeneration::handle`: reload row; if status is not `pending` or `submitting`, return. If `now() >= created_at + 1h` while `submitting`: `fail(UnconfirmedSubmit)` plus log. Else `client->create($generation)`:
   - snapshot: `apply` and end.
   - `PixelforgeRejected` with `isRetryable()`: if `submit_attempts + 1 >= 8` then `fail(code)` else increment attempts and `release(max(retryAfter, 5 * 2^(n-1)) capped at 300)`.
   - other `PixelforgeRejected`: `fail(code)`, log when `shouldLog()`.
   - `OutcomeUnknown`: `markSubmitting`, `release(min(30 * 2^(n-1), 300))` using the same counter column.
4. Job `$tries = 0` with `retryUntil()` = `created_at + 1h + 10 min` as a safety net; the real give-up is the explicit check in step 3, so the failed state and message are ours, not Laravel's `MaxAttemptsExceeded`. `failed(Throwable)` hook also calls `fail(...)` with the generic message, so an unexpected exception can never leave a row in flight.

### Applier rules (the shared contract for 004)

```
apply(g, snapshot):
  transaction { g = lockForUpdate(g)
    if g.status.isFinal(): return false
    if snapshot.status.rank() <= g.status.rank() and snapshot adds nothing new: return false
    g.pixelforge_id ??= snapshot.id; g.rates ??= snapshot.rates; g.started_at ??= snapshot.started_at
    if snapshot.status == succeeded: require usage and rates; cost = usage.cost(Rates(g.rates)); cents = Charge::chargeCents(cost)
    if snapshot.status == failed: cost = 0; cents = 0
    save; if now final: Event::dispatch(GenerationFinalized) after commit }
```

"Adds nothing new" lets a late POST response of equal rank still fill `pixelforge_id` and `rates` when a webhook arrived first without them; it never changes status. Rates and `pixelforge_id` are write-once.

### Why these choices

- uuid primary key: the same value is the idempotency key, metadata and route key; no second identifier to keep in sync.
- Per-user row lock instead of a unique partial index: the limit is a count, not a uniqueness rule; locking the user row is the smallest correct serialization and Postgres-native.
- `pending` is distinct from `submitting`: `pending` is certainly not at Pixelforge; `submitting` may be. The job's guard and the 1-hour rule key off that difference.
- CHECK constraints in the migration: money invariants should survive a bug in PHP (constitution I, V).
- `PixelforgeClient` is a concrete final class; tests use `Http::fake`. An interface would have one implementation.

## Contracts

`POST /generations` JSON: `{prompt, size, quality, reference_images?}`. 201 `{"id":"<uuid>","status":"pending","label":"queued"}` for JSON requests; for Inertia requests a redirect back with flash `generation_id`. 401 guest, 422 validation or in-flight limit, 429 throttle, 503 pricing down.

`GET /generations/{uuid}/retry` -> 200 `{"prompt","size","quality","reference_images"}`; 403 other user; 404 unknown uuid.

Pixelforge request: `POST {base}/generations`, `Authorization: Bearer`, `Idempotency-Key: <uuid>`, JSON body `{prompt,size,quality,reference_images,metadata:{local_id}}`.

## Project Structure

```text
specs/003-generate/{spec,plan,research,data-model,tasks,analyze}.md, checklists/requirements.md
app/Enums/{GenerationStatus,PixelforgeErrorCode}.php
app/Models/Generation.php (+ User::generations)
app/Pixelforge/{PixelforgeClient,GenerationSnapshot,PixelforgeRejected,OutcomeUnknown,InvalidSnapshot}.php
app/Generations/{CreateGeneration,GenerationStateApplier}.php
app/Events/GenerationFinalized.php
app/Jobs/SubmitGeneration.php
app/Http/{Requests/StoreGenerationRequest,Controllers/GenerationController}.php
app/Policies/GenerationPolicy.php
database/migrations/*_create_generations_table.php, database/factories/GenerationFactory.php
tests/Unit/Enums/*, tests/Unit/Pixelforge/*, tests/Feature/Generations/*
```

## Complexity Tracking

None. Rejected on purpose: a `PixelforgeClient` interface (one implementation), a state-machine package, a separate `GenerationEvents` table (004), a result/Decision type for the job (exceptions are enough), Redis locks (row lock suffices), config values for cap and window.
