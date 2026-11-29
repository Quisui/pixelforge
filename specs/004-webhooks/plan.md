# Implementation Plan: Webhooks and Catch-up

**Branch**: `004-webhooks` | **Date**: 2026-11-29 | **Spec**: [spec.md](spec.md)

## Summary

One route, one pure signature verifier, one table, one queued job that only translates an event into a snapshot and hands it to 003's `GenerationStateApplier`, and one throttled catch-up job that polls stuck rows. All state and money logic stays in the applier; this spec adds no state rules. No interfaces, no new packages, no scheduler.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44 (uses 003: `Generation`, `GenerationStatus`, `GenerationSnapshot`, `GenerationStateApplier`, `SubmitGeneration`, `PixelforgeClient`, `GenerationFactory`)
**Storage**: PostgreSQL 17; new table `webhook_events`; queue and cache use the app defaults (database in production; tests use `Queue::fake` and the array cache)
**Testing**: Pest on Postgres, test database `pixelforge_test_004` (`DB_DATABASE=pixelforge_test_004`; `phpunit.xml` unchanged)
**Constraints**: duplicates decided by a unique index; HTTP response under 10 s with no outbound call; final rows immutable (applier)
**Scale/Scope**: about 12 small files, about 55 tests

## Constitution Check

| Principle | Status |
|---|---|
| I Money | No money code here. Settlement happens only inside the applier (one lock, once). Tests prove one settlement under duplicates, permutations and webhook-plus-poll. |
| II Idempotency, forward-only | Event stored by unique `event_id`; duplicates counted, never re-applied; job exits unless the row is `received`; applier rank rule rejects stale snapshots. |
| III Resilience | Signature with `hash_equals` and 300 s window before any processing; retries by Pixelforge answered 2xx fast; polling catches lost deliveries; per-row isolation in catch-up. |
| IV Test-first | Tasks are test, then code, per story. |
| V Simplicity | No client interface, no event bus, no per-event handler classes: one job, one applier. No cron. Throttle via `Cache::add`, not a package. |
| VI Security | Raw-body HMAC, constant-time compare, secret only from config, never logged, CSRF exempt for this route only, route throttled, fail closed without a secret. |
| VII UX | N/A here; timeline data supports the 005 "duplicate ignored" wording. |
| VIII Theme | N/A. |

No violations. Re-checked after design: unchanged.

## Design

| File | Responsibility |
|---|---|
| `app/Pixelforge/WebhookSignature.php` | `final`; `verify(string $rawBody, string $header, string $secret, int $now): bool`. Parses `t` and every `v1`, checks the window, recomputes `hash_hmac('sha256', "$t.$rawBody", $secret)`, `hash_equals` per candidate. No exceptions, no I/O. |
| `app/Enums/WebhookEventStatus.php` | `received`, `processed`, `ignored_stale`, `unknown_generation`; `label()` for 005 ("applied", "ignored (older)", "unknown generation"). |
| `database/migrations/..._create_webhook_events_table.php` | table, unique `event_id`, CHECKs, indexes (see data-model). |
| `app/Models/WebhookEvent.php` | casts (`payload` array, enum, datetimes), `belongsTo(Generation)`, `isDuplicated()`, `duplicateCount()`. Fillable explicit. |
| `app/Models/Generation.php` | add `webhookEvents()` hasMany ordered by `received_at` (one line; file owned by 003). |
| `app/Webhooks/RecordWebhookEvent.php` | action: `__invoke(array $payload, int $attempt): bool` (true when new). One transaction: `insertOrIgnore`; on 0 rows `update deliveries = deliveries + 1, last_received_at, attempt = greatest(...)`; on 1 row `ApplyWebhookEvent::dispatch($eventId)->afterCommit()`. |
| `app/Http/Controllers/PixelforgeWebhookController.php` | invokable and thin: secret check, `WebhookSignature::verify` on `$request->getContent()`, decode and shape check, ping shortcut, `RecordWebhookEvent`, `CatchUpGenerations::dispatchThrottled()`, `response()->noContent(200)`-style 200. |
| `app/Jobs/ApplyWebhookEvent.php` | `ShouldQueue`, `$tries = 3`, `backoff [10, 60]`. Transaction: lock the event row; exit unless `received`; resolve generation by `local_id`; `GenerationSnapshot::fromApi`; `apply()`; write outcome. No state rules. |
| `app/Jobs/CatchUpGenerations.php` | `static dispatchThrottled(): void` (atomic `Cache::add`, try/catch + log) and `handle(PixelforgeClient, GenerationStateApplier)`: select, poll, apply, re-dispatch. Constants: stale 2 min, batch 25, lock 60 s. |
| `app/Http/Middleware/QueueCatchUp.php` | appended to the `web` group; only when `$request->user()`; calls `dispatchThrottled()`; always `$next`. |
| `app/Pixelforge/PixelforgeClient.php` | add `find(string $pixelforgeId): GenerationSnapshot` (GET `/generations/{id}`, same headers and timeout; 404 and others raise the 003 exceptions `PixelforgeRejected` / `OutcomeUnknown`). |
| `bootstrap/app.php` | `validateCsrfTokens(except: ['webhooks/pixelforge'])`; middleware append. |
| `routes/web.php` | `Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)->middleware('throttle:webhooks')`. |
| `app/Providers/AppServiceProvider.php` | `webhooks` limiter: 300 per minute per IP. |
| `database/factories/WebhookEventFactory.php` | states `received`, `processed`, `duplicated`. |
| `tests/Support/PixelforgeWebhook.php` | helper: `signedPost($payload, ?$t, ?$secret)` returning the TestCase call with raw body and header, fixtures for processing, succeeded, failed, ping. |

### Receive flow

1. Secret empty: log, 500.
2. `verify(rawBody, header, secret, time())` false: 400.
3. `json_decode` and shape check false: 400.
4. `type = ping`: 200.
5. `RecordWebhookEvent` (transaction; job after commit). New or duplicate, answer 200.
6. After the DB work, `CatchUpGenerations::dispatchThrottled()` (swallows errors), then 200.

### Apply flow (`ApplyWebhookEvent`)

```
transaction {
  e = WebhookEvent lockForUpdate find(eventId); if !e or e.status != received: return
  id = e.payload.data.object.metadata.local_id
  g  = isUuid(id) ? Generation find(id) : null
  if !g: e.status = unknown_generation; log; save; return
  moved = applier.apply(g, GenerationSnapshot::fromApi(e.payload.data.object))
  e.status = moved ? processed : ignored_stale; e.generation_id = g.id; e.processed_at = now(); save
}
```

The applier takes its own `lockForUpdate` on the generation inside this transaction (nested transaction is a savepoint). Lock order is always event then generation; the applier never touches events, so no cycle.

### Catch-up flow (`CatchUpGenerations::handle`)

1. `queued`/`processing` with `pixelforge_id`, `updated_at < now-2m`, oldest first, limit 25: `client->find` then `applier->apply`; per-row `try/catch (Throwable)` logging the uuid.
2. `pending`/`submitting`, `updated_at < now-2m`, limit 25: `SubmitGeneration::dispatch($generation)`.
3. `WebhookEvent` `received` with `received_at < now-2m`, limit 25: `ApplyWebhookEvent::dispatch($eventId)`.

### Why these choices

- **Queue after commit, unique index first**: duplicates and concurrency are settled by Postgres, so no read-then-write race.
- **One row per event, count deliveries**: satisfies "never recorded twice" literally while keeping the delivery history for the timeline.
- **Object status over event type**: the generation object is the full truth and works the same for webhook and poll, so one applier path serves both.
- **Local id in metadata, not `pixelforge_id`**: a webhook can arrive before our POST response stored `pixelforge_id`; `local_id` is ours from the start.
- **Catch-up inside request lifecycle, not cron**: the app hibernates and a cron would wake the database all day (about $19 a month, owner decision); the managed queue runs jobs when the web app sleeps.
- **Re-dispatching `SubmitGeneration`** reuses 003's idempotent resend and one-hour give-up instead of duplicating that logic.

## Contracts

`POST /webhooks/pixelforge`, headers `Pixelforge-Signature: t=<unix>,v1=<hex>` (required), `Pixelforge-Event-Id`, `Pixelforge-Event-Type`, `Pixelforge-Delivery-Attempt` (informational; the body `id` is authoritative). Body JSON `{id, type, created_at, data:{object}}`. Responses: 200 (accepted, duplicate, ping), 400 (signature, window, shape), 429 (throttle), 500 (no secret configured or server error).

Pixelforge request added: `GET {base}/generations/{id}` with `Authorization: Bearer`.

## Project Structure

```text
specs/004-webhooks/{spec,plan,research,data-model,tasks,analyze}.md, checklists/requirements.md
app/Pixelforge/WebhookSignature.php (+ PixelforgeClient::find)
app/Enums/WebhookEventStatus.php
app/Models/WebhookEvent.php (+ Generation::webhookEvents)
app/Webhooks/RecordWebhookEvent.php
app/Http/Controllers/PixelforgeWebhookController.php
app/Http/Middleware/QueueCatchUp.php
app/Jobs/{ApplyWebhookEvent,CatchUpGenerations}.php
database/migrations/*_create_webhook_events_table.php, database/factories/WebhookEventFactory.php
tests/Support/PixelforgeWebhook.php, tests/Unit/Pixelforge/WebhookSignatureTest.php, tests/Feature/Webhooks/*
```

## Complexity Tracking

None. Rejected on purpose: a handler class per event type (one applier path), a `duplicate` row per delivery (breaks one-row-per-event), a scheduler or cron command (hibernation cost), synchronous apply in the controller (owner chose queued), a webhook package (constitution V), an interface for the client (one implementation).
