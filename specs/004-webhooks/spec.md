# Feature Specification: Webhooks and Catch-up

**Feature Branch**: `004-webhooks`

**Created**: 2026-11-29

**Status**: Draft

**Input**: User description: "Receive Pixelforge webhooks: verify the signature on the raw body, store each event once, apply it through the shared GenerationStateApplier in a queued job, survive duplicates, out-of-order and early events, record an event timeline for the History page, and catch up by polling when deliveries are lost. No UI, no balances."

## Glossary

(Terms from 001 to 003 apply: Generation, Snapshot, Applier, Local id, Settle.)

- **Event**: one Pixelforge webhook delivery payload `{id: evt_..., type, created_at, data: {object: <generation>}}`. The same event can be delivered several times (at-least-once).
- **Delivery**: one HTTP POST from Pixelforge. Several deliveries can carry one event.
- **Timeline**: the ordered list of stored events for one generation. 005 renders it (for example "processing, succeeded, duplicate ignored").
- **Catch-up**: a throttled queued job that asks Pixelforge for the current state of generations that look stuck, because webhook delivery is not guaranteed and the app hibernates.
- **Applier**: `GenerationStateApplier` from 003. `apply(Generation, GenerationSnapshot): bool` returns true only when the row moved forward. Rank-forward only, final rows immutable, no `metadata` column, no `GenerationFinalized` event (003 skeptic answers).

## Event outcome

`received` (stored, not yet applied) -> exactly one of `processed` (the row moved forward), `ignored_stale` (the row was already at or past that state), `unknown_generation` (no local generation for it, for example another environment). The outcome is final and written once. A duplicate delivery never changes it; it only counts (`deliveries`).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - A signed event is accepted, stored once and queued (Priority: P1)

Pixelforge POSTs an event. The app checks the signature on the raw body, stores the event, queues the job, and answers 2xx well inside 10 seconds.

**Why this priority**: signature verification and "a duplicate is never recorded twice" are named assessment requirements.

**Independent Test**: Pest feature tests posting fixtures signed with the test secret; `Queue::fake`.

**Acceptance Scenarios**:

1. **Given** a valid `generation.succeeded` payload with a correct `Pixelforge-Signature` and a timestamp within 300 s, **When** it is POSTed to `/webhooks/pixelforge` with no session and no CSRF token, **Then** 200, one `webhook_events` row (`event_id`, `type`, `payload`, `received_at`, `status` `received`, `deliveries` 1) and one `ApplyWebhookEvent` job dispatched after the transaction commits.
2. **Given** the signature header is missing, malformed, has a wrong `v1`, signs a different body (even one byte or whitespace changed), or uses another secret, **Then** 400, nothing stored, nothing queued.
3. **Given** a correct signature but `t` older (or newer) than 300 s from now, **Then** 400, nothing stored.
4. **Given** a body that is not JSON, or lacks `id`, `type` or (for non-ping) `data.object`, **Then** 400 after the signature passed, nothing stored.
5. **Given** a `ping` event with a valid signature, **Then** 200 and nothing stored or queued.
6. **Given** the webhook secret is not configured, **Then** every delivery gets 500, nothing stored, an admin log entry (fail closed, never accept unsigned).
7. **Given** any outcome above, **Then** the secret and the signature header are never written to logs or the response.

---

### User Story 2 - Duplicate deliveries are acknowledged and never applied twice (Priority: P1)

**Why this priority**: assessment requirement; Pixelforge sends `[duplicate]` test prompts' events twice and retries on slow responses.

**Acceptance Scenarios**:

1. **Given** an event already stored, **When** the same `id` arrives again (even with a different `Pixelforge-Delivery-Attempt`), **Then** 200, still exactly one row for that `event_id`, `deliveries` is 2, `last_received_at` updated, no second job, and the row's outcome is unchanged.
2. **Given** two identical deliveries arrive at the same moment, **Then** one row, `deliveries` 2, one job (the unique index decides; no check-then-insert).
3. **Given** a duplicate delivery of an event that is still `received` (job not run yet), **Then** 200 and no second job.
4. **Given** the same event is applied twice by two job runs (queue redelivery), **Then** the second run exits at once because the row is no longer `received`.

---

### User Story 3 - Events apply forward-only, in any order, even before the POST returns (Priority: P1)

**Why this priority**: robustness is the second grading criterion; settlement correctness is the first.

**Acceptance Scenarios**:

1. **Given** a `queued` generation and a `generation.processing` event, **Then** the job calls the applier, the generation becomes `processing`, the event is `processed`, `generation_id` is set on the event.
2. **Given** a `processing` generation and a `succeeded` event with usage, **Then** the generation settles through the applier (cost, charge, image fields) and the event is `processed`.
3. **Given** a `succeeded` generation and a late `generation.processing` event, **Then** the generation is unchanged and the event is `ignored_stale`.
4. **Given** a final generation and an opposite final event (`failed` after `succeeded`), **Then** nothing changes and the event is `ignored_stale`.
5. **Given** the succeeded event arrives before the processing event, and the processing event later, **Then** the end state equals the in-order run; one settlement.
6. **Given** a `pending` generation (the POST response is still in flight) and an event for it, **Then** the event is applied normally (the local row exists before the POST is sent); when `SubmitGeneration` later gets its 202, the applier ignores that older snapshot.
7. **Given** every permutation of {processing, succeeded} events with duplicates, **Then** the settled values are identical and `apply()` returned true at most once for the final state.
8. **Given** the event's `type` disagrees with `data.object.status`, **Then** the object is authoritative; `type` is only stored.
9. **Given** the applier throws (for example a `succeeded` object without usage), **Then** the job fails and is retried by the queue; the event stays `received`; the generation is unchanged.

---

### User Story 4 - An event for a generation we do not know is acknowledged (Priority: P2)

**Why this priority**: the Pixelforge account may be shared by several environments (local, prod, other candidates' tooling); a 4xx would trigger pointless retries.

**Acceptance Scenarios**:

1. **Given** an event whose `data.object.metadata.local_id` is missing, not a uuid, or matches no row, **Then** the receive answers 200, the job marks the event `unknown_generation` and writes one info log line with the event id (no payload, no prompt).
2. **Given** an event for a generation owned by another user, **Then** it is applied like any other (ownership does not matter to Pixelforge events; the id match is the authority).

---

### User Story 5 - Catch-up polling recovers lost or never-sent work (Priority: P1)

**Why this priority**: delivery is not guaranteed and the app sleeps; without this a lost webhook leaves a generation stuck and money unsettled.

**Independent Test**: `Http::fake`, `Cache` array store, `Queue::fake` for dispatch, direct `handle()` for the job.

**Acceptance Scenarios**:

1. **Given** any authenticated web request or any accepted webhook, **When** no catch-up was queued in the last minute, **Then** exactly one `CatchUpGenerations` job is queued; further requests in that minute queue nothing (atomic `Cache::add`, so concurrent requests queue one).
2. **Given** guests and the webhook route with an invalid signature, **Then** no catch-up is queued.
3. **Given** `queued` or `processing` generations with a `pixelforge_id` whose `updated_at` is older than 2 minutes, **When** the job runs, **Then** each is fetched with `GET /v1/generations/{pixelforge_id}` and the snapshot goes through the applier.
4. **Given** `pending` or `submitting` generations older than 2 minutes, **Then** `SubmitGeneration` is dispatched again for each (003 resend path with the same idempotency key; it decides replay, give-up at 1 hour, or exit).
5. **Given** final generations or rows younger than 2 minutes, **Then** they are not touched.
6. **Given** Pixelforge answers 404, 5xx, a timeout or a bad body for one generation, **Then** the error is logged (uuid only), that row is skipped, the others are still processed, the job does not fail.
7. **Given** at most 25 candidate rows per run (oldest first), **Then** a backlog is cleared over several runs.
8. **Given** events stored as `received` for more than 2 minutes (queue hiccup), **Then** the job re-dispatches `ApplyWebhookEvent` for them (idempotent).
9. **Given** a webhook and a poll apply the same final snapshot, **Then** one settlement; the second sees a final row.

---

### User Story 6 - The timeline data is ready for the History page (Priority: P2)

**Acceptance Scenarios**:

1. **Given** a generation with events, **Then** `Generation::webhookEvents()` returns them ordered by `received_at`, each exposing `type`, `status`, `deliveries`, `received_at`, `last_received_at`, `attempt` (highest `Pixelforge-Delivery-Attempt` seen), and the resulting generation status can be read from `payload`.
2. **Given** an event with `deliveries` > 1, **Then** `isDuplicated()` is true and `duplicateCount()` is `deliveries - 1`, so 005 can print "duplicate ignored" without a second row.
3. **Given** `unknown_generation` events, **Then** `generation_id` is null and they never appear in any user's timeline.

---

### Edge Cases

- Body read twice or re-encoded by middleware: the signature is checked on `$request->getContent()` before any parsing; JSON is decoded from the same string.
- `Pixelforge-Signature` with several `v1=` parts (secret rotation): accepted when any matches; non-hex or wrong-length values never match; compare with `hash_equals` only.
- Empty or non-numeric `t`: 400.
- Replay of an old valid delivery after 300 s: 400, so Pixelforge's own retry of an old event after a long outage is rejected by the window; catch-up polling covers those generations.
- A delivery that arrives while the DB is unreachable: Laravel returns 500, Pixelforge retries.
- Event stored but dispatch lost (queue outage): the row stays `received`; catch-up re-dispatches it and polls the generation.
- The generation was anonymized-user's: unaffected, applier does not look at users.
- Payload size: Pixelforge objects are small; the request body is capped by PHP's `post_max_size`.
- Cache store down or queue unavailable while queuing catch-up: the exception is caught and logged; a user request or a webhook response never fails because of catch-up.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: `POST /webhooks/pixelforge` MUST be unauthenticated, exempt from CSRF, throttled per IP (generous), and respond only 200, 400 or 500.
- **FR-002**: The signature MUST be verified on the raw body before any parsing: header `Pixelforge-Signature: t=<unix>,v1=<hex>`, `v1 = HMAC-SHA256(secret, "<t>.<raw body>")` hex, compared with `hash_equals`; `abs(now - t) <= 300` else 400. The secret comes from `config('services.pixelforge.webhook_secret')` and an empty secret fails closed with 500.
- **FR-003**: Verification MUST live in one small class (`WebhookSignature`) with no framework dependency in its method (testable without HTTP).
- **FR-004**: After verification the body MUST decode to an object with string `id`, `type` and, unless `type = ping`, an object `data.object`; else 400.
- **FR-005**: `ping` MUST return 200 and store nothing.
- **FR-006**: For other types, in ONE transaction: `insertOrIgnore` into `webhook_events` keyed by `event_id` (unique index); if a row was inserted, dispatch `ApplyWebhookEvent` with `afterCommit`; if not, increment `deliveries`, set `last_received_at` and `attempt = greatest(attempt, header)`, and dispatch nothing. The unique index, not a prior SELECT, decides duplicates.
- **FR-007**: The HTTP response MUST NOT wait for the applier or for Pixelforge.
- **FR-008**: `ApplyWebhookEvent` (queued, 3 tries, backoff 10/60 s) MUST: load the event; exit if its status is not `received`; resolve the generation by `payload.data.object.metadata.local_id` (a valid uuid existing in `generations`); build `GenerationSnapshot::fromApi(data.object)`; call `GenerationStateApplier::apply`; then set status `processed` (true) or `ignored_stale` (false), `generation_id`, `processed_at`. No state logic in the job.
- **FR-009**: The generation lookup, snapshot parse, applier call and event status update MUST be one DB transaction, so the generation move and the event outcome commit together; a retried job is safe either way because `apply` is idempotent.
- **FR-010**: An unresolvable generation MUST set the event `unknown_generation`, leave `generation_id` null, and log one line with the event id; the HTTP response was already 200.
- **FR-011**: `webhook_events` MUST be one row per `event_id`, with a CHECK on `status`, `deliveries >= 1`, and indexes on `(generation_id, received_at)` and `(status, received_at)`.
- **FR-012**: `CatchUpGenerations::dispatchThrottled()` MUST use `Cache::add('catch-up-generations', true, 60)` and queue the job only when it returns true; it MUST be called from one middleware (authenticated web requests) and from the webhook controller after a successful receive; any exception MUST be swallowed and logged.
- **FR-013**: `CatchUpGenerations` MUST apply the rules of User Story 5: 2-minute staleness, max 25 rows per run, fetch via `PixelforgeClient::find(string $pixelforgeId): GenerationSnapshot`, apply through the applier, re-dispatch `SubmitGeneration` for `pending` and `submitting`, re-dispatch `ApplyWebhookEvent` for stale `received` events, per-row error isolation.
- **FR-014**: The Pixelforge GET MUST reuse the client's base URL, key handling and 10 s timeout from 003 (key only in `Authorization`, never logged).
- **FR-015**: Logs MUST contain event ids and generation uuids only; never the secret, the signature header, the API key, prompts or payloads.
- **FR-016**: The timeline MUST be readable through `WebhookEvent` and `Generation::webhookEvents()` with the helpers named in User Story 6; no UI.
- **FR-017**: No new package, no interface with one implementation, no scheduler or cron entry (the app hibernates), no change to the applier or the generations table.

### Key Entities

- **WebhookEvent**: one stored event, its payload, outcome and delivery count; belongs to a generation when known.
- **WebhookEventStatus**: enum `received`, `processed`, `ignored_stale`, `unknown_generation`.
- **WebhookSignature**: pure verifier.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Tests cover: valid event, duplicate, concurrent duplicate, out-of-order (processing after succeeded), event before the POST response, bad signature, stale timestamp, ping, unknown generation, catch-up throttle (each as its own named test).
- **SC-002**: Applying any permutation and any duplication of one generation's events yields one settlement and identical final values.
- **SC-003**: `webhook_events` can never hold two rows for one `event_id` (unique index, tested directly).
- **SC-004**: A lost webhook is repaired by catch-up in a test: row `processing`, 3 minutes old, Pixelforge says `succeeded`, one job run settles it.
- **SC-005**: `composer quality-gate` passes on `pixelforge_test_004`.

## Assumptions

- 003-generate is merged first (or the branch is rebased on it) and provides `Generation` (uuid key, `pixelforge_id`, status enum, no `metadata` column), `GenerationStatus`, `GenerationSnapshot::fromApi`, `GenerationStateApplier::apply(): bool`, `SubmitGeneration`, `PixelforgeClient`, `GenerationFactory` states. Pixelforge echoes the `metadata` we sent (`local_id` = our uuid) on every generation object, so webhook payloads carry it. The client builds that metadata itself (003 answer S3).
- Webhook headers and signature scheme are as in the Pixelforge docs (verified 2026-11-29 in the brief); fixtures are copied from the docs when implementing T003.
- Laravel Cloud runs a managed queue worker, so queued jobs run while the web app hibernates; any request wakes the app.
- The cache store is shared between web processes (database cache in production), so `Cache::add` is atomic enough for a once-a-minute throttle.

## Out of Scope

- 005-history-ui: rendering the timeline, status polling UI, image copy.
- 006-balances-security: ledger and holds (they hook into settlement later), extra throttles, audit trail.
- 007-deploy-reviewer: registering the webhook URL and secret at Pixelforge, production queue worker.
- Replaying or deleting stored events, an admin screen for events, retention or pruning of `webhook_events`.
- Recording poll results in the timeline (see Open questions).

## Open questions

1. **`duplicate` as a status.** The brief lists `duplicate` among statuses; because "one row per event_id" is required and the unique index forbids a second row, I made it a count (`deliveries`) with `isDuplicated()`, so the outcome of the first delivery stays visible. Default taken: no `duplicate` status value. Say so if you want it stored.
2. **Extra `received` status.** The row exists before the job runs, so it needs an initial state. Default: `received`.
3. **Poll results in the timeline?** Catch-up repairs are invisible to the History timeline today. Adding a synthetic row (`event_id = poll_<uuid>`) is easy but muddies the "webhook events" table. Default: not recorded; the generation's own `updated_at` shows it.
4. **Retention.** `payload` stores the full generation object (prompt, signed image URL). Default: keep forever (small volume, take-home); a prune job can come later.
5. **Throttle value.** Default 300 requests per minute per IP on the route; Laravel Cloud may present proxy IPs, so keep it high or drop it if you prefer.
6. **Missing secret behaviour.** Default 500 and a log line; the alternative (400) would be indistinguishable from a bad signature in Pixelforge's delivery log.
