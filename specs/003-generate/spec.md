# Feature Specification: Generate (Submit and Settle)

**Feature Branch**: `003-generate`

**Created**: 2026-11-29

**Status**: Draft

**Input**: User description: "The generate backend: a generations table, the submit form request (reusing the 002 input rules), a queued SubmitGeneration job that talks to Pixelforge with an idempotency key and handles every error code, the shared GenerationStateApplier that applies a provider snapshot forward-only and settles money exactly once, the max-2-in-flight rule, and a retry-prefill route. No webhooks, no history UI, no balances."

## Glossary

(Terms from 001-foundation and 002-money apply: Generation, Estimate, Hold, Charge, Provider cost, Nanodollar, Frozen rates.)

- **Snapshot**: a generation object as Pixelforge returns it (POST response, later a webhook payload or a poll), parsed into one immutable value (`GenerationSnapshot`).
- **Applier**: `GenerationStateApplier`, the single place that moves a local generation to the state a snapshot describes. Reused by 004 (webhooks, polling).
- **Local id**: our generation uuid. It is the `Idempotency-Key` and also sent as `metadata.local_id`.
- **In flight**: a generation whose local status is `pending`, `submitting`, `queued` or `processing`.
- **Confirming**: the user-facing label of `submitting`: the POST was sent but its outcome is unknown.
- **Settle**: set provider cost and charge on a final generation. Done once.

## Local status

`pending` (0) -> `submitting` (1) -> `queued` (2) -> `processing` (3) -> `succeeded` | `failed` (4, final). The rank only goes up. `pending` means "accepted locally, not sent yet" and displays as `queued`; `submitting` displays as `Confirming...`. The four labels `queued`, `processing`, `succeeded`, `failed` are unchanged (constitution VII).

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Submitting records a generation and queues the send (Priority: P1)

A logged-in user submits prompt, size, quality and up to 4 reference image URLs. The app validates, stores a `pending` generation with the estimate, and queues the job that sends it. The response returns immediately.

**Why this priority**: it is the entry point of the whole product; every later spec builds on the row.

**Independent Test**: Pest feature test with `Queue::fake` and `Http::fake` for the pricing call.

**Acceptance Scenarios**:

1. **Given** valid input, **When** the user POSTs `/generations`, **Then** one row exists with status `pending`, the user's id, the exact prompt, size, quality, reference images, the estimate min and max (nanodollars and cents) computed by the 002 estimator, and `SubmitGeneration` is dispatched with that row.
2. **Given** a prompt with leading or trailing spaces, **When** submitted, **Then** the stored prompt equals the posted string exactly, equals the string the estimate counted, and equals the string later sent to Pixelforge (no trimming anywhere).
3. **Given** invalid size, quality, more than 4 references, a non-URL reference, an empty or whitespace-only prompt, or a prompt over 4,000 characters, **When** submitted, **Then** a 422 names the field and no row is created.
4. **Given** a guest, **Then** the request is refused (401 for JSON); **Given** too many submits in a minute, **Then** 429.
5. **Given** the pricing service is unreachable and uncached, **Then** a 503 JSON error with a plain message; no row is created.
6. **Given** a client-supplied `status`, `user_id`, `metadata` or cost field, **Then** it is ignored (not mass-assigned).

---

### User Story 2 - The applier settles money once, forward-only (Priority: P1)

Whatever the source of a snapshot (POST response now, webhook or poll in 004), applying it moves the generation forward only, never changes a final generation, and sets provider cost and charge exactly once.

**Why this priority**: correct money and robustness are the top grading criteria; this class is the heart of both.

**Independent Test**: Pest tests that call the applier directly with hand-built snapshots in every order.

**Acceptance Scenarios**:

1. **Given** a `pending` row and a `queued` snapshot with `gen_` id and rates, **Then** status `queued`, `pixelforge_id` set, `rates` stored as returned (frozen).
2. **Given** a `succeeded` snapshot with usage 115 / 1,530 / 6,450 / 8,000 and rates 5 / 10 / 40 / 12.50, **Then** `provider_cost_nano` = 373,875,000, `charged_cents` = 47, `completed_at` set, image url and expiry stored, usage stored.
3. **Given** a `failed` snapshot, **Then** provider cost 0, charge 0, error code and message stored.
4. **Given** the same succeeded snapshot applied twice, **Then** the second call changes nothing (same cost, same charge, `updated_at` untouched) and the finalized event fires once.
5. **Given** a final row, **When** a `queued`, `processing`, or opposite-final snapshot arrives, **Then** nothing changes.
6. **Given** a `processing` snapshot after a `succeeded` one, or `queued` after `processing`, **Then** it is ignored.
7. **Given** a snapshot for `succeeded` without usage or without rates anywhere (snapshot or row), **Then** the applier throws and the row is unchanged (no guess).
8. **Given** two applier calls racing on one row, **Then** exactly one settles (row lock); the other sees a final row.
9. **Given** the applier receives rates different from already-frozen rates, **Then** the stored rates win and cost uses them.

---

### User Story 3 - Every Pixelforge error code is handled by code, not text (Priority: P1)

The job branches on `error.code` and HTTP status. Nothing is billed or held on rejection; the user sees a clear message.

**Why this priority**: robustness is the second grading criterion; each code is a graded behavior.

**Independent Test**: one `Http::fake` Pest test per code, plus the `[blocked]` and `[overloaded]` keyword prompts.

**Acceptance Scenarios**:

1. **Given** a 202 response, **Then** the snapshot is applied (status `queued`, or later if the response says so) and the job ends.
2. **Given** 429 `rate_limit_exceeded`, 429 `concurrency_limit_exceeded`, or 503 `overloaded` with `Retry-After`, **Then** the job is released for at least that many seconds with a growing backoff (the larger of `Retry-After` and the backoff step), the row stays `pending`, and the attempt count rises.
3. **Given** the retryable rejection repeats up to the attempt cap, **Then** the generation fails with $0 and a message that Pixelforge is busy and the user can retry.
4. **Given** 429 `daily_limit_exceeded`, **Then** failed $0 immediately, message: Pixelforge's daily limit is used up, try after 00:00 UTC.
5. **Given** 400 `content_policy_violation` (prompt contains `[blocked]`), **Then** failed $0, message: the prompt was rejected, change it.
6. **Given** 401 `invalid_api_key`, **Then** failed $0, user message "Generation is temporarily unavailable", and an admin log entry (no secret in it).
7. **Given** 409 `idempotency_key_reused` or 422 `validation_failed`, **Then** failed $0 with a generic "could not be submitted" message and an admin log entry (both indicate a bug here, never user error).
8. **Given** the same job runs several times, **Then** every request carries the same `Idempotency-Key` (row uuid), the same body, and `metadata.local_id` equal to that uuid.
9. **Given** a prompt with `[overloaded]`, **Then** the 503 path above is followed until the cap, then failed $0. (Pixelforge also rejects some creates at random with 503.)
10. **Given** an unknown error code on a 4xx, **Then** failed $0 with the generic message and a log entry; an unknown code on a 5xx follows story 4.

---

### User Story 4 - Unknown outcome stays "Confirming..." and resolves by idempotent replay (Priority: P1)

If the POST times out or the connection drops, we cannot know whether Pixelforge created the generation. The row shows `Confirming...` and the same request is retried with the same key until it resolves, for up to 1 hour.

**Why this priority**: constitution III; treating an unknown outcome as free or failed is a money bug.

**Independent Test**: `Http::fake` connection exceptions then success; time travel past 1 hour.

**Acceptance Scenarios**:

1. **Given** a connection error, timeout, or 5xx other than a coded 503, **Then** status becomes `submitting` and the job is released with a growing delay; the user is not charged and nothing is marked failed.
2. **Given** a later retry returns 202 (replay of the same key, possibly `Idempotent-Replayed: true`), **Then** the snapshot is applied and the generation continues normally, with no duplicate generation at Pixelforge.
3. **Given** the outcome is still unknown 1 hour after the row's creation, **Then** the generation becomes failed with $0, a message that submission could not be confirmed, and an admin log entry naming the uuid.
4. **Given** the generation already reached `queued` or later by another path (webhook in 004) while the job waited, **Then** the job exits without calling Pixelforge.
5. **Given** a webhook (004) applied a snapshot before the POST response, **When** the POST response is applied late, **Then** it is ignored if older, and fills `pixelforge_id` and `rates` if still missing.

---

### User Story 5 - At most 2 generations in flight per user (Priority: P2)

**Why this priority**: keeps one user from taking the account-wide limit of 3; owner decision.

**Acceptance Scenarios**:

1. **Given** a user with 2 in-flight generations, **When** they submit a third, **Then** 422 with the message "You already have 2 generations in progress. Wait for one to finish." and no row.
2. **Given** a user with 1 in flight and 5 finished, **Then** a new submit succeeds.
3. **Given** another user has 2 in flight, **Then** this user is unaffected.
4. **Given** two submits at the same moment from a user with 1 in flight, **Then** at most one is accepted (the check and insert are serialized per user).

---

### User Story 6 - Retry prefill (Priority: P2)

**Why this priority**: the Retry button creates a new generation from an old one; the backend supplies the old inputs.

**Acceptance Scenarios**:

1. **Given** the owner of a generation, **When** they GET `/generations/{uuid}/retry`, **Then** JSON with `prompt`, `size`, `quality`, `reference_images` (nothing else: no cost, no ids).
2. **Given** another user (non-admin), **Then** 403; an admin receives the data; a guest is refused.
3. **Given** the prefill is submitted, **Then** it is an ordinary new generation with a new uuid and idempotency key; the old row is untouched.

---

### User Story 7 - Deleting a user keeps their generations (Priority: P2)

Carries 001 FR-007.

**Acceptance Scenarios**:

1. **Given** a user with generations, **When** the account is anonymized (`User::anonymize`), **Then** all generation rows remain unchanged and still reference the same `user_id`.
2. **Given** a hard `DELETE` of a user row that has generations, **Then** the database refuses it (foreign key without cascade), and the generations remain.

### Edge Cases

- Job runs twice for one row (duplicate dispatch): the second run sees a row past `pending`/`submitting` and exits, or replays the same key harmlessly.
- `Retry-After` missing or not an integer on 429/503: use 5 seconds.
- Retry-After huge (e.g. 3,600): capped at 5 minutes so the 1-hour rule stays reachable.
- The POST response is `202` but not parseable or has a status outside the known four: treated as unknown outcome (story 4), logged.
- Reference image URLs are sent as given; Pixelforge does not download them.
- A user deleted (anonymized) while their generation is in flight: the job continues and settles; ownership is unchanged.
- Time zones: all timestamps are stored with time zone; completion day for billing is UTC (008).
- Queue connection `sync` in tests: `Queue::fake` is used where the job body is not under test.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: A `generations` table MUST store: uuid primary key, `user_id` foreign key without cascade, nullable unique `pixelforge_id`, `status`, `prompt`, `size`, `quality`, `reference_images` (json), `metadata` (json), nullable `rates` (json, frozen), nullable `usage` (json), estimate min and max in nanodollars and cents, nullable `provider_cost_nano`, nullable `charged_cents`, nullable `error_code` and `error_message`, nullable `image_url` and `image_url_expires_at`, `submit_attempts`, nullable `started_at` and `completed_at`, and timestamps, all with time zone.
- **FR-002**: The database MUST enforce: allowed `status` values; `pixelforge_id` uniqueness; `charged_cents >= 0` and `provider_cost_nano >= 0`; a failed row has cost 0 and charge 0; a `succeeded` or `failed` row has `completed_at`, `provider_cost_nano` and `charged_cents` set.
- **FR-003**: `GenerationStatus` MUST be a backed enum with `rank()`, `isFinal()`, `isInFlight()` and `label()` (user-facing label).
- **FR-004**: `POST /generations` MUST require authentication, be throttled, validate with the shared `GenerationInputRules`, compute the estimate with the 002 estimator, create a `pending` row and dispatch `SubmitGeneration` after the transaction commits.
- **FR-005**: The stored prompt, the estimated prompt and the sent prompt MUST be the same exact string; the `prompt` input MUST be exempt from whitespace trimming on both `/estimate` and `/generations`.
- **FR-006**: A user MUST have at most 2 in-flight generations; the check and the insert MUST be serialized per user (row lock on the user), and the rejection MUST be a 422 with a clear message.
- **FR-007**: `SubmitGeneration` MUST send `POST /v1/generations` with `Idempotency-Key` = the row uuid, body `prompt`, `size`, `quality`, `reference_images`, `metadata` = `{"local_id": "<uuid>"}`; the body MUST be byte-identical on every attempt.
- **FR-008**: The job MUST branch on HTTP status and `error.code` through one mapping (`PixelforgeErrorCode`), never on message text.
- **FR-009**: `rate_limit_exceeded`, `concurrency_limit_exceeded` and `overloaded` MUST release the job with `max(Retry-After, backoff step)` seconds (capped at 300), keep the row `pending`, increment `submit_attempts`, and fail the generation with $0 after 8 attempts.
- **FR-010**: `daily_limit_exceeded`, `content_policy_violation`, `invalid_api_key`, `idempotency_key_reused`, `validation_failed` and unknown 4xx codes MUST fail the generation with $0 and a code-specific user message; `invalid_api_key`, `idempotency_key_reused`, `validation_failed` and unknown codes MUST also write an admin log entry.
- **FR-011**: A timeout, connection error, 5xx without a known code, or unparseable success body MUST set `submitting` and retry the same request; after 1 hour from row creation it MUST fail the generation with $0 and write an admin log entry.
- **FR-012**: `GenerationStateApplier::apply(Generation, GenerationSnapshot)` MUST, inside a transaction holding a row lock: ignore a final row; ignore a snapshot whose status rank is not higher than the row's; otherwise update status, `pixelforge_id` (if empty), frozen `rates` (if empty), timestamps, image fields, error fields.
- **FR-013**: On a `succeeded` snapshot the applier MUST compute provider cost with `TokenUsage::cost(Rates)` from the frozen rates, charge with `Nanodollars::chargeCents`, and store both once together with usage; on `failed` it MUST store 0 and 0. A `succeeded` snapshot lacking usage or rates MUST throw without changing the row.
- **FR-014**: The applier MUST fire a `GenerationFinalized` event after commit, once, when a row becomes final. This event is the seam for 006 (settle the hold) and 005 (copy the image). No listener exists in this spec.
- **FR-015**: Local failures (rejections, give-up) MUST go through the same locked path (`GenerationStateApplier::fail`) so that a final row can never be overwritten and the finalized event fires once.
- **FR-016**: The POST response MUST be applied through the applier like any other snapshot; the job contains no state-transition logic of its own.
- **FR-017**: `GET /generations/{generation}/retry` MUST return only `prompt`, `size`, `quality`, `reference_images`, for the owner or an admin (policy), 403 otherwise.
- **FR-018**: Generations MUST keep referencing their user after `User::anonymize()`, and a hard delete of a user with generations MUST fail at the database.
- **FR-019**: The Pixelforge HTTP calls MUST use the base URL and API key from `config('services.pixelforge')`, send the key only in the `Authorization` header, set a request timeout of 10 seconds, and never log the key or request headers.
- **FR-020**: No ledger, no hold, no balance check, no image download, no webhook route, no polling, no history page and no new package are added. The creation transaction and the finalized event are the documented seams for 006.

### Key Entities

- **Generation**: one image request and its lifecycle, estimate, frozen rates, usage, and settled money.
- **GenerationSnapshot**: immutable parse of a Pixelforge generation object.
- **PixelforgeErrorCode**: enum of the documented error codes with retry policy and user message.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: The worked example (high, 1536x1024, 2 refs, max usage) ends as `provider_cost_nano` 373,875,000 and `charged_cents` 47 through the applier in an automated test.
- **SC-002**: A generation applied with any permutation of snapshots {queued, processing, succeeded} and any duplicates ends with identical settled values; settlement happens once (finalized event count = 1).
- **SC-003**: Every documented error code (`rate_limit_exceeded`, `concurrency_limit_exceeded`, `daily_limit_exceeded`, `overloaded`, `content_policy_violation`, `invalid_api_key`, `idempotency_key_reused`, `validation_failed`) and the timeout path has a test.
- **SC-004**: Across all retries of one job, all requests share one Idempotency-Key and one body (asserted by `Http::assertSent`).
- **SC-005**: A failed generation always has cost 0 and charge 0, also at the database level.
- **SC-006**: `composer quality-gate` passes.

## Assumptions

- 002-money is merged first: `Size`, `Quality`, `Rates`, `TokenUsage`, `Nanodollars` (`parseRate`, `formatNano`), `Charge` (markup, `chargeCents`, `formatCents`), `PricingTable`, `PricingSource`, pure `Estimator::estimate(PricingTable, prompt, Size, Quality, refCount)`, and `GenerationInputRules` exist as described in its plan and round-2 changes. Method names are taken from there; if the final names differ, only call sites change.
- Pixelforge returns, on a generation: `id`, `status`, `rates`, `usage` (token ints), `error` (`code`, `message`), `image_url`, `image_url_expires_at`, `started_at`, `completed_at` (verified in the public docs on 2026-11-29).
- The queue is the database queue in production and `sync` in tests; delays are released through Laravel's job `release()`.
- Pixelforge enforces 3 concurrent generations per account across all users; the per-user limit of 2 is a courtesy, so concurrency 429 still must be handled.
- The give-up window is measured from the generation's `created_at`.

## Out of Scope

- 004-webhooks: webhook route, signature check, event storage, polling and reconcile; they call the applier built here.
- 005-history-ui: the generate page, history list, status display, image copy to private storage (`GenerationFinalized` listener).
- 006-balances-security: credits ledger, hold at submit, settle on final, "cannot afford" rule, throttling beyond the submit route.
- 007-deploy-reviewer, 008-admin-report.

## Open questions

1. The page that receives the redirect after a successful submit does not exist until 005; this spec returns 201 JSON for JSON requests and a redirect back with a flash `generation_id` otherwise. Confirm 005 will own the final destination.
2. Attempt cap 8 and the 300 s ceiling for retryable rejections are our choice (about 5 to 10 minutes in total). Acceptable, or should busy be retried longer before failing?
