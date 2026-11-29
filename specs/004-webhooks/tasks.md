# Tasks: Webhooks and Catch-up

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md)
**Order**: TDD. Each test task is written and seen red before its implementation task. `[P]` = independent files. Run `DB_DATABASE=pixelforge_test_004 ./vendor/bin/pest <path>` per task; `composer quality-gate` at the end. Prerequisite: 003-generate merged into this branch (or rebased on it).

## Phase 0: Setup

- [ ] T001 Create database `pixelforge_test_004` (`createdb`); confirm Pest runs on it via the `DB_DATABASE` override; confirm 003 names exist (`GenerationStateApplier::apply(): bool`, `GenerationSnapshot::fromApi`, `SubmitGeneration`, `PixelforgeClient`, factory states). If a name differs, adjust call sites only. Set `PIXELFORGE_WEBHOOK_SECRET` for tests through `config(['services.pixelforge.webhook_secret' => 'whsec_test'])` in the helper (never read `.env`).
- [ ] T002 Fetch the webhook section of https://pixelforge.promptedit.dev/docs and note any header or payload difference from the brief in `research.md` (one line).

## Phase 1: Signature verifier (US1)

- [ ] T003 [P] [US1] Test `tests/Unit/Pixelforge/WebhookSignatureTest.php`: valid header passes; one changed body byte fails; trailing newline added fails; wrong secret fails; missing `t`, missing `v1`, empty header, garbage, non-numeric `t`, non-hex or wrong-length `v1` fail; two `v1` parts where only the second matches passes; `t` at exactly now-300 and now+300 passes, now-301 and now+301 fail; uses a known vector computed in the test with `hash_hmac` (not the class). Also assert via a code search test that `hash_equals` is used (grep the class source in the test).
- [ ] T004 [P] [US1] Create `app/Pixelforge/WebhookSignature.php`. Make T003 green.

## Phase 2: Table, model, enum (US2, US6)

- [ ] T005 [P] [US2] Test `tests/Feature/Webhooks/WebhookEventSchemaTest.php`: factory row inserts; second row with the same `event_id` throws (unique); `status` CHECK rejects `bogus`; `deliveries = 0` rejected; `processed` without `processed_at` rejected; `processed` without `generation_id` rejected; `unknown_generation` with null generation accepted; deleting a generation that has events throws (FK).
- [ ] T006 [US2] Create migration `create_webhook_events_table`, `app/Enums/WebhookEventStatus.php`, `app/Models/WebhookEvent.php`, `Generation::webhookEvents()`, `database/factories/WebhookEventFactory.php`. Make T005 green.
- [ ] T007 [US6] Test `tests/Unit/Models/WebhookEventTest.php` and a feature case: `isDuplicated()` and `duplicateCount()` for deliveries 1 and 3; `$generation->webhookEvents` is ordered by `received_at` then `id` and excludes events of other generations and null-generation events; `label()` non-empty for every status.

## Phase 3: Receive endpoint (US1, US2)

- [ ] T008 [US1] Create test helper `tests/Support/PixelforgeWebhook.php`: `signedWebhook($payload, ?int $t, ?string $secret)` posts the raw JSON string with a correct `Pixelforge-Signature` and the three informational headers; payload builders for processing, succeeded (usage 115/1,530/6,450/8,000, rates 5/10/40/12.50, `metadata.local_id`), failed and ping copied from the docs shapes; a raw `postRaw` for tampering. Autoload via `tests/Pest.php` uses/ require.
- [ ] T009 [US1] Test `tests/Feature/Webhooks/ReceiveWebhookTest.php` with `Queue::fake`: valid succeeded event -> 200, one row (`status` received, `deliveries` 1, payload equals body), one `ApplyWebhookEvent` queued; no session, no CSRF token needed; **bad signature** (wrong `v1`, body altered after signing, missing header, other secret) -> 400, zero rows, zero jobs; **stale timestamp** (t = now-301) and future (now+301) -> 400, zero rows; **ping** -> 200, zero rows, zero jobs; invalid JSON, missing `id`, missing `data.object` -> 400; missing secret config -> 500, zero rows, `Log::spy` error without the secret or header; throttle: the 301st request in a minute -> 429.
- [ ] T010 [US2] Test `tests/Feature/Webhooks/DuplicateEventTest.php`: **duplicate** same body twice -> both 200, one row, `deliveries` 2, one job total; higher `Pixelforge-Delivery-Attempt` raises `attempt`, lower never lowers; duplicate of an already `processed` row keeps status and does not queue; a duplicate whose JSON differs in `data` but has the same id keeps the first payload; concurrency: two connections inserting the same id yield one row and `deliveries` 2 (use a second DB connection with `DB::connection` or `insertOrIgnore` twice in `DB::transaction` and assert the second returns 0).
- [ ] T011 [US1] Create `app/Webhooks/RecordWebhookEvent.php`, `app/Http/Controllers/PixelforgeWebhookController.php`, route, `webhooks` limiter in `AppServiceProvider`, CSRF exception in `bootstrap/app.php`; stub `ApplyWebhookEvent` (constructor with event id, empty `handle`) and `CatchUpGenerations::dispatchThrottled()` as no-op so T009-T010 compile. Make T009-T010 green.

## Phase 4: Apply job (US3, US4)

- [ ] T012 [US3] Test `tests/Feature/Webhooks/ApplyWebhookEventTest.php` part 1 (calls `handle()` directly): `queued` generation + processing event -> generation `processing`, event `processed`, `generation_id` set, `processed_at` set; `processing` + succeeded event -> settles 373,875,000 nano / 47 cents (worked example), event `processed`; failed event -> failed $0; `pending` generation + processing event (**webhook before POST response**) -> applied; then run `SubmitGeneration` with a 202 `queued` snapshot via `Http::fake` -> generation unchanged, one settlement later.
- [ ] T013 [US3] Test part 2 (**out of order and stale**): succeeded generation + late processing event -> generation unchanged (same `updated_at`), event `ignored_stale`, `generation_id` set; failed event after succeeded -> unchanged, `ignored_stale`; succeeded event, then processing, then queued -> end state identical to in-order; every permutation of {processing, succeeded} with duplicates (via `RecordWebhookEvent` then `handle`) ends identical with `apply` returning true for the final state once (spy the applier or count `completed_at` writes).
- [ ] T014 [US3] Test part 3 (job safety): second `handle()` of a `processed` event does nothing (no applier call, `updated_at` unchanged); event with `type` `generation.processing` but object status `succeeded` settles as succeeded; a succeeded object without usage makes `handle()` throw, generation unchanged, event still `received`; rolled-back transaction leaves no half state; job config `tries` 3 and `backoff` [10, 60].
- [ ] T015 [US4] Test part 4 (**unknown generation**): `local_id` missing, `local_id` = `not-a-uuid`, and a valid uuid with no row each -> event `unknown_generation`, `generation_id` null, `processed_at` set, `Log::spy` info line with the event id and without the prompt or payload; no exception.
- [ ] T016 [US3] Create `app/Jobs/ApplyWebhookEvent.php` per plan (lock event row, guard, resolve, snapshot, apply, write outcome in one transaction). Make T012-T015 green. No state logic beyond reading the applier's boolean.
- [ ] T017 [US3] End-to-end test with `Queue` not faked (sync connection): post a signed succeeded event for a `processing` generation -> 200 and the generation is settled and the event `processed` in one test; `[duplicate]` style: post twice -> one settlement, `deliveries` 2.

## Phase 5: Catch-up (US5)

- [ ] T018 [US5] Test `tests/Unit/Pixelforge/PixelforgeClientFindTest.php` (`Http::fake`): URL `/generations/gen_x`, Bearer header, 10 s timeout, 200 -> snapshot; 404 -> `PixelforgeRejected(not_found)`; 500, timeout and unparseable body -> `OutcomeUnknown`; key never in exception messages. Then add `PixelforgeClient::find`.
- [ ] T019 [US5] Test `tests/Feature/Generations/CatchUpThrottleTest.php` (array cache, `Queue::fake`): first authenticated GET dispatches one `CatchUpGenerations`; second, third request within the minute dispatch none; after `travel(61)->seconds()` one more; guest requests and an invalid-signature webhook dispatch none; an accepted webhook dispatches one (and not when the lock is held); `Cache::add` throwing (swap the cache store with a throwing fake) neither fails the request nor the webhook (200) and logs once; two simultaneous calls of `dispatchThrottled()` queue one.
- [ ] T020 [US5] Test `tests/Feature/Generations/CatchUpGenerationsTest.php` (`Http::fake`, `Queue::fake`): **lost webhook** processing row 3 minutes old and Pixelforge returns succeeded -> settled (worked example), one HTTP GET; row 1 minute old, final rows, and rows without `pixelforge_id` are not fetched; `pending` and `submitting` rows older than 2 minutes -> `SubmitGeneration` dispatched once each, younger ones not; stale `received` events -> `ApplyWebhookEvent` dispatched, fresh ones not; one 404, one 500 and one timeout among three rows -> the third still applied, the job does not throw, `Log::spy` shows uuids only; more than 25 candidates -> exactly 25 handled, oldest first; webhook and poll both applying the same succeeded snapshot -> one settlement.
- [ ] T021 [US5] Create `app/Jobs/CatchUpGenerations.php` (static `dispatchThrottled`, `handle`), `app/Http/Middleware/QueueCatchUp.php`, register it in the `web` group in `bootstrap/app.php`, call `dispatchThrottled()` from the controller after a successful receive. Make T018-T020 green.

## Phase 6: Polish

- [ ] T022 Secret self-check: `grep -rn "webhook_secret\|Pixelforge-Signature" app` shows the secret read only in the controller and no `Log::` call receiving the header, body, or secret.
- [ ] T023 Float and trust self-check: `grep -nE "float|round\(|==" app/Pixelforge/WebhookSignature.php` shows no float and no `==` comparison of signatures.
- [ ] T024 Review for SOLID: controller has no domain logic, job has no state rules, verifier has no framework calls, no duplicated status strings; refactor if needed. Confirm FR-017 (no new package, no scheduler entry, no change to generations table or applier) by `git diff --stat main`.
- [ ] T025 Run `composer quality-gate` (Pest, Pint, Larastan, vue-tsc, audits) green on `pixelforge_test_004`.
- [ ] T026 Commit as `feat(webhooks): ...` per phase or in a few commits; no push.

## Dependencies

T003-T004 independent. T005-T006 independent of T003. T007 needs T006. T008 needs T004, T006. T009-T010 need T008. T011 needs T004, T006. T012-T017 need T011, 003's applier and factory. T018 needs 003's client. T019-T021 need T016, T018. T022-T026 last.

## Coverage

US1: T003-T004, T008-T011. US2: T005-T006, T010-T011. US3: T012-T014, T016-T017. US4: T015-T016. US5: T018-T021. US6: T006-T007. FR-001: T009, T011. FR-002: T003-T004, T009. FR-003: T003-T004. FR-004: T009. FR-005: T009. FR-006: T010-T011. FR-007: T011 (no outbound call: `Http::assertNothingSent` in T009). FR-008: T012-T016. FR-009: T014. FR-010: T015. FR-011: T005. FR-012: T019, T021. FR-013: T020-T021. FR-014: T018. FR-015: T009, T015, T022. FR-016: T007. FR-017: T024. SC-001: T009, T010, T012-T015, T019. SC-002: T013. SC-003: T005. SC-004: T020. SC-005: T025.
