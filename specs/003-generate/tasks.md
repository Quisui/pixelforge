# Tasks: Generate (Submit and Settle)

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md)
**Order**: TDD. Each test task is written and seen red before its implementation task. `[P]` = independent files. Run `DB_DATABASE=pixelforge_test_003 ./vendor/bin/pest <path>` per task; `composer quality-gate` at the end. Prerequisite: 002-money merged into this branch.

## Phase 0: Setup

- [ ] T001 Create database `pixelforge_test_003` (`createdb`); confirm Pest runs on it via the `DB_DATABASE` env override. No tracked file changes.

## Phase 1: Enums (US2 foundation)

- [ ] T002 [P] [US2] Test `tests/Unit/Enums/GenerationStatusTest.php`: ranks (pending 0 ... failed 4), `isFinal`, `isInFlight`, `label()` (pending -> `queued`, submitting -> `Confirming...`), rank never equal between non-final statuses.
- [ ] T003 [P] [US2] Create `app/Enums/GenerationStatus.php`.
- [ ] T004 [P] [US3] Test `tests/Unit/Enums/PixelforgeErrorCodeTest.php`: `fromResponse` maps each documented code; unknown code on 4xx -> `Unknown`; retryable set is exactly rate_limit, concurrency_limit, overloaded; every case has a non-empty user message; `shouldLog` true for invalid_api_key, idempotency_key_reused, validation_failed, Unknown.
- [ ] T005 [P] [US3] Create `app/Enums/PixelforgeErrorCode.php`.

## Phase 2: Table and model (US1, US7)

- [ ] T006 [US7] Test `tests/Feature/Generations/GenerationSchemaTest.php`: factory row inserts; status CHECK rejects `bogus`; failed row with charge > 0 rejected; succeeded row without cost or `completed_at` rejected; negative cost rejected; duplicate `pixelforge_id` rejected; two null `pixelforge_id` allowed; `DB::table('users')->delete()` of a user with a generation throws (FK, no cascade).
- [ ] T007 [US7] Create migration `create_generations_table` (columns, FK `restrictOnDelete`, indexes, CHECKs), `app/Models/Generation.php`, `User::generations()`, `database/factories/GenerationFactory.php` with the six status states (final states set cost, charge, `completed_at` consistently).
- [ ] T008 [US7] Test (same file or `tests/Feature/Generations/UserDeletionKeepsGenerationsTest.php`): `User::anonymize()` leaves generation rows byte-identical and `user_id` unchanged (FR-007 of 001).

## Phase 3: Snapshot parsing (US2)

- [ ] T009 [US2] Test `tests/Unit/Pixelforge/GenerationSnapshotTest.php` with the four documented payload shapes (queued, processing, succeeded with usage and image, failed with error): parsed fields, `TokenUsage` built, `total_tokens` ignored; unknown status, missing id, non-string rate, negative token count throw `InvalidSnapshot`.
- [ ] T010 [US2] Create `app/Pixelforge/GenerationSnapshot.php` and `InvalidSnapshot.php`.

## Phase 4: The applier (US2) - money core

- [ ] T011 [US2] Test `tests/Feature/Generations/GenerationStateApplierTest.php`, part 1: pending + queued snapshot -> queued, `pixelforge_id` and frozen rates set; queued -> processing; processing -> succeeded settles 373,875,000 nano / 47 cents (worked example) with usage, image fields, `completed_at`; failed settles 0 / 0 with error fields.
- [ ] T012 [US2] Test part 2 (forward-only, immutability): final row ignores every later snapshot (including opposite final); processing after succeeded ignored; queued after processing ignored; same succeeded snapshot twice -> second returns false, values and `updated_at` unchanged; stored rates win over different snapshot rates; succeeded without usage or without rates throws and row unchanged.
- [ ] T013 [US2] Test part 3 (permutations, SC-002): every permutation and duplication of {queued, processing, succeeded} ends identical and `Event::fake` sees `GenerationFinalized` exactly once; late equal-rank snapshot fills missing `pixelforge_id` and rates without changing status (webhook-before-POST case, US4.5).
- [ ] T014 [US2] Test part 4 (`fail()` and `markSubmitting`): `fail` on a non-final row -> failed $0 with code and message and one event; `fail` on a final row returns false and changes nothing; `markSubmitting` only moves `pending` -> `submitting`.
- [ ] T015 [US2] Create `app/Events/GenerationFinalized.php` and `app/Generations/GenerationStateApplier.php` (one private `transition()`: transaction, `lockForUpdate`, terminal and rank guards, write once, `DB::afterCommit` event). Make T011-T014 green.
- [ ] T016 [US2] Test a real concurrency case: two applier calls on the same row inside separate DB connections or a sequential simulation with a stale model instance (the stale instance must not overwrite settled values). Fix the applier if red.

## Phase 5: Submit endpoint (US1, US5)

- [ ] T017 [US1] Test `tests/Feature/Generations/PromptExactnessTest.php`: leading and trailing spaces survive `/estimate` and `/generations` unchanged; whitespace-only prompt -> 422 on both. Then edit `bootstrap/app.php` (`trimStrings(except: ['prompt'])`) and add `regex:/\S/` to `GenerationInputRules` (shared with 002).
- [ ] T018 [US1] Test `tests/Feature/Generations/StoreGenerationTest.php` with `Queue::fake` and `Http::fake` (pricing fixture): valid POST creates one `pending` row with user, exact fields, estimate min and max equal to `Estimator` output (worked example: 286,225,000/36 and 373,875,000/47), `metadata.local_id` = id, `SubmitGeneration` dispatched once with that row; 201 JSON shape; Inertia request redirects back with flash.
- [ ] T019 [US1] Test validation and auth in the same file: each invalid field -> 422 and zero rows and zero jobs; guest 401; 11th request in a minute 429; pricing down -> 503 JSON, zero rows; client-supplied `status`, `user_id`, `metadata`, `charged_cents` ignored.
- [ ] T020 [US5] Test `tests/Feature/Generations/InFlightLimitTest.php`: 2 in flight (mix of pending, submitting, queued, processing) -> third is 422 with the exact message and no row; 1 in flight + 5 final -> accepted; other user unaffected; final states do not count; a stale count race: two sequential submits when 1 in flight yield exactly one success.
- [ ] T021 [US1] Create `SubmitGeneration` skeleton (constructor takes the Generation; empty `handle`), `app/Http/Requests/StoreGenerationRequest.php`, `app/Generations/CreateGeneration.php`, `app/Http/Controllers/GenerationController@store`, routes, the `generate` limiter, `app/Policies/GenerationPolicy.php`. Make T017-T020 green. Leave a `// 006: reserve hold here` comment inside the transaction.

## Phase 6: Pixelforge client and job (US3, US4)

- [ ] T022 [US3] Test `tests/Unit/Pixelforge/PixelforgeClientTest.php` (`Http::fake`): request URL, `Authorization: Bearer <key>`, `Idempotency-Key` = uuid, body keys exactly prompt/size/quality/reference_images/metadata.local_id, 10 s timeout; 202 -> snapshot; each coded error -> `PixelforgeRejected` with the code and `Retry-After` seconds (missing or non-integer -> 5; huge value passed through, capped later); connection exception, timeout, 500 and unparseable 202 body -> `OutcomeUnknown`; unknown 4xx code -> `PixelforgeRejected(Unknown)`; the API key never appears in exception messages.
- [ ] T023 [US3] Create `app/Pixelforge/PixelforgeClient.php`, `PixelforgeRejected.php`, `OutcomeUnknown.php`.
- [ ] T024 [US3] Test `tests/Feature/Generations/SubmitGenerationTest.php` part 1 (success and permanent failures), one test per case using the real job via `dispatchSync`/`handle`: 202 queued -> `queued`, `pixelforge_id` and rates set; `[blocked]` prompt faked as 400 `content_policy_violation` -> failed $0 with the policy message; `daily_limit_exceeded`; `invalid_api_key` (message "temporarily unavailable", `Log::spy` sees an error without the key); `idempotency_key_reused`; `validation_failed`; unknown 4xx code. Failed rows have cost 0, charge 0, `GenerationFinalized` once.
- [ ] T025 [US3] Test part 2 (retryable): `rate_limit_exceeded`, `concurrency_limit_exceeded`, `[overloaded]` 503 each release the job with `max(Retry-After, backoff)` seconds, row stays `pending`, `submit_attempts` increments; delays grow 5,10,20,40,80,160,300; Retry-After 3,600 is capped at 300; the 8th rejection fails the row $0 with the busy message; a 202 after two 503s ends `queued`.
- [ ] T026 [US3] Test part 3 (idempotency, SC-004): across 3 retried attempts `Http::assertSent` shows the same `Idempotency-Key`, identical body bytes and `metadata.local_id` = uuid; a prompt with leading spaces is sent exactly.
- [ ] T027 [US4] Test part 4 (unknown outcome): connection exception -> row `submitting`, job released, no failure, charge null; next attempt 202 (with `Idempotent-Replayed: true`) -> `queued`; time travel +61 minutes while still unknown -> failed $0, unconfirmed message, `Log::spy` error with uuid; row already `queued` (set by another path) -> job makes zero HTTP calls; row already final -> zero calls.
- [ ] T028 [US4] Test part 5: an unexpected exception inside `handle` triggers the job `failed()` hook which fails the row $0 (no row stays in flight forever); a second `handle` run after a first success is a no-op.
- [ ] T029 [US3] Implement `app/Jobs/SubmitGeneration.php` per plan (constants for cap 8, ceiling 300 s, window 1 hour; `$tries = 0`, `retryUntil`, `failed()`), moving no state logic out of the applier. Make T024-T028 green.

## Phase 7: Retry prefill (US6)

- [ ] T030 [US6] Test `tests/Feature/Generations/RetryPrefillTest.php`: owner gets exactly the four fields (assert no other keys); other user 403; admin 200; guest 401; unknown uuid 404; posting the prefill creates a new row with a different uuid and leaves the old row unchanged.
- [ ] T031 [US6] Add `GenerationController@retry`, route, policy `view` (owner or admin). Make T030 green.

## Phase 8: Polish

- [ ] T032 Float self-check: `grep -nE "float|\(int\)|round\(|ceil\(|floor\(" app/Generations app/Pixelforge app/Jobs app/Enums/GenerationStatus.php app/Enums/PixelforgeErrorCode.php` returns nothing money-related.
- [ ] T033 Secret self-check: `grep -rn "api_key\|webhook_secret" app/Pixelforge app/Jobs app/Generations` shows only the `config(...)` read in the client; no `Log::` call receives request headers.
- [ ] T034 Review for SOLID: job has no transition logic, controller has no domain logic, no duplicated message strings; refactor if needed.
- [ ] T035 Run `composer quality-gate` (Pest, Pint, Larastan, vue-tsc, audits) green on `pixelforge_test_003`.
- [ ] T036 Commit as `feat(generate): ...` per phase or in a few commits; no push.

## Dependencies

T002-T005 independent. T006-T007 (needs enums). T008 needs T007. T009-T010 need T003. T011-T016 need T007, T010 and 002's `Rates`, `TokenUsage`, `Charge`. T017 needs 002's rules. T018-T021 need T007, T015 (not for the job body), 002's estimator. T022-T023 need T010, T005. T024-T029 need T015, T021, T023. T030-T031 need T021.

## Coverage

US1: T017-T021. US2: T002-T003, T009-T016. US3: T004-T005, T022-T026, T029. US4: T027-T029. US5: T020. US6: T030-T031. US7: T006-T008. FR-001/002: T006-T007. FR-003: T002-T003. FR-004/005: T017-T021. FR-006: T020. FR-007: T022-T026. FR-008: T004-T005. FR-009: T025. FR-010: T024. FR-011: T027. FR-012/013: T011-T015. FR-014/015: T013-T015. FR-016: T024, T029. FR-017: T030-T031. FR-018: T006, T008. FR-019: T022, T033. FR-020: T034 (review).
