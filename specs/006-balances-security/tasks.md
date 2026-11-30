# Tasks: Balances and Security

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md)
**Order**: TDD. Each test task is written and seen red before its implementation task. `[P]` = independent files. Run `DB_DATABASE=pixelforge_test_006 ./vendor/bin/pest <path>` per task; `composer quality-gate` at the end. Prerequisite: 003-generate merged into this branch (with skeptic answers S1 to S9 applied).

## Phase 0: Setup

- [ ] T001 Create database `pixelforge_test_006` (`createdb`); confirm Pest runs on it via the `DB_DATABASE` override. Confirm 003 code is present (`GenerationStateApplier`, `CreateGeneration`); if `transition()` still returns void, note it for T020. No tracked file changes.

## Phase 1: Ledger table (US1)

- [ ] T002 [P] [US1] Test `tests/Unit/Enums/CreditPackTest.php`: values 5, 10, 25 map to 500, 1000, 2500 cents; labels `$5`, `$10`, `$25`; `tryFrom(7)` is null.
- [ ] T003 [P] [US1] Create `app/Enums/CreditKind.php` and `app/Enums/CreditPack.php`.
- [ ] T004 [US1] Test `tests/Feature/Credits/CreditEntrySchemaTest.php`: factory rows insert; bogus kind, positive hold, negative topup, positive charge, negative release rejected by CHECK; hold without `generation_id` rejected; topup with a `generation_id` rejected; topup without `request_key` rejected; second hold, release or charge for one generation rejected; one of each kind allowed; same `request_key` twice for one user rejected, for two users allowed; two null keys allowed; user hard delete and generation hard delete with entries throw (FK); `User::anonymize()` leaves entries identical.
- [ ] T005 [US1] Test `CreditEntryAppendOnlyTest`: `update()` and `delete()` on a model throw `LogicException`; `created_at` set, no `updated_at` column.
- [ ] T006 [US1] Create migration `create_credit_entries_table` (columns, FKs, CHECKs, indexes via `DB::statement`), `CreditEntry`, `CreditEntryFactory`, `User::creditEntries()`, `Generation::creditEntries()`. Migration also inserts the `signup` 100-cent top-up for every existing user with `ON CONFLICT DO NOTHING`. Make T004-T005 green.
- [ ] T007 [US1] Test the backfill: with users created before the migration (run the migration in a test using `Schema`/`migrate:rollback --step=1` then `migrate`), each gets exactly one signup entry; running the insert again adds none.

## Phase 2: CreditLedger (US1, US3, US4)

- [ ] T008 [US1] Test `tests/Feature/Credits/CreditLedgerTest.php` part 1: `available` sums signed entries per user and ignores others; `available` of a user with no entries is 0; `topup` returns true then false for the same key and adds one row; `held` equals holds without release.
- [ ] T009 [US3] Test part 2 (hold and settle): `hold` appends `-estimate_max_cents`; second `hold` call no-op; `settle` of a succeeded generation (hold 47, charged 47) appends release +47 and charge -47; failed appends release only; `settle` run 5 times leaves one release and one charge (count in SQL); `settle` with no hold entry on a success appends only the charge; failure with no hold appends nothing; `settle` on a non-final generation throws and appends nothing; charge above hold leaves a negative balance, charge exact, and a warning is logged without secrets.
- [ ] T010 [US3] Create `app/Credits/CreditLedger.php` (`available`, `held`, `topup`, `hold`, `settle`, `unsettledGenerations()`), using `insertOrIgnore`. Make T008-T009 green.

## Phase 3: Signup and reviewer credit (US1)

- [ ] T011 [US1] Test `tests/Feature/Credits/SignupCreditTest.php`: registering through the Fortify route yields available 100 and one `signup` entry; failed registration (validation) leaves no entry; `CreateNewUser` called twice for two emails gives each user their own entry; a ledger failure rolls back the user (same transaction).
- [ ] T012 [US1] Edit `app/Actions/Fortify/CreateNewUser.php`: wrap create plus `CreditLedger::topup($user, 100, 'signup')` in `DB::transaction`. Make T011 green. (The reviewer `reviewer` 1,000-cent top-up is created by 007 through `CreditLedger::topup`; a ledger test in T008 already proves the key rule.)

## Phase 4: Hold at submit (US2)

- [ ] T013 [US2] Test `tests/Feature/Credits/SubmitHoldTest.php` (`Queue::fake`, `Http::fake` pricing): available 100, estimate max 47 -> generation `pending`, one hold -47 tied to it, available 53; hold equals the row's `estimate_max_cents`; a client-sent `estimate`, `hold` or `cents` field is ignored; available exactly equal to max is accepted (becomes 0); retry prefill then submit creates a second generation with its own hold.
- [ ] T014 [US2] Test blocking: available 30 vs max 47 -> 422 JSON with `code` `insufficient_credits`, message containing `$0.47` and `$0.30`, `credits_url` ending `/credits`; zero generations, zero entries added, zero jobs; Inertia request redirects back with error bag `credits`; negative balance blocks; pricing down still 503 (not 422) with no rows.
- [ ] T015 [US2] Test atomicity: force the hold insert to fail (a temporary DB trigger or an event listener on `CreditEntry::creating` throwing) -> no generation row exists; force generation creation to fail -> no hold.
- [ ] T016 [US2] Test concurrency (SC-004): with a second DB connection, two submits racing with balance for exactly one (and max in-flight not reached) create one generation and one hold; the loser gets `insufficient_credits`.
- [ ] T017 [US2] Create `app/Credits/InsufficientCredits.php`; edit `app/Generations/CreateGeneration.php` (balance check after the lock and estimate, hold after the insert; remove the 006 comment). Make T013-T016 green.

## Phase 5: Settle on final (US3)

- [ ] T018 [US3] Test `tests/Feature/Credits/FinalizedListenerTest.php` end to end through the applier with real snapshots: pending + hold 47, then queued, processing, succeeded (47 cents) -> release and charge appended once, available = start - 47; failed snapshot -> release only, available = start; duplicate succeeded snapshot, stale processing after final, and opposite final snapshot append nothing and dispatch no event (`Event::fake` count = 1 per generation); `fail()` (local reject, 1-hour give-up) releases the hold.
- [ ] T019 [US3] Test `SettleCredits` itself: runs queued with `afterCommit`; listener run twice is a no-op; a thrown ledger error is retried (listener `tries` 5); no entry for a generation not final.
- [ ] T020 [US3] Edit `app/Generations/GenerationStateApplier.php` so `transition()` returns bool "became final" and `apply`/`fail` dispatch `GenerationFinalized` only when true; create `app/Events/GenerationFinalized.php` if 003 removed it (S7) and `app/Listeners/SettleCredits.php`; register through Laravel event discovery. Make T018-T019 green and re-run the 003 applier tests unchanged.
- [ ] T021 [US3] Test `tests/Feature/Credits/SettleMissingCommandTest.php`: final generations lacking entries (event faked away) are settled; settled ones untouched; non-final ones skipped; second run output "0 settled" and no new rows. Create `app/Console/Commands/SettleMissingCredits.php` using `CreditLedger::unsettledGenerations()`.

## Phase 6: Buy credits (US4)

- [ ] T022 [US4] Test `tests/Feature/Credits/PurchaseTest.php`: pack 10 + token -> one topup 1000 with the token, 201 JSON with `available_cents`, Inertia redirect back with success flash; same token again -> 200, `added:false`, still one entry; 20 sequential repeats -> one entry; concurrent pair on two connections -> one entry (SC-003); same token by another user -> own entry; pack 7, missing or non-uuid token, amount field sent -> 422 and nothing added; guest 401; unverified 403 or redirect to verify; 7th request in a minute 429.
_Superseded by rulings B3/B6 (ADR 0001)._
- [ ] T023 [US4] Create `app/Http/Requests/PurchaseCreditsRequest.php`, `app/Http/Controllers/CreditController@purchase`, route `POST credits/purchase` (`auth`, `verified`, `throttle:purchase`), limiter in `AppServiceProvider`. Make T022 green.
_Superseded by rulings B3/B6 (ADR 0001)._

## Phase 7: Credits page backend (US5)

- [ ] T024 [US5] Test `tests/Feature/Credits/CreditsPageTest.php` with `assertInertia`: component `credits/Index`; `balance_cents`, `held_cents` correct after a hold; three packs with cents; `purchase_token` is a uuid and changes per request; entries newest first, 20 per page, only own; another user's entries absent; guest redirected; unverified redirected.
_Superseded by rulings B3/B6 (ADR 0001)._
- [ ] T025 [US5] Add `CreditController@index`, route `GET credits`. Make T024 green.

## Phase 8: Access control (US6)

- [ ] T026 [US6] Test `tests/Feature/Security/AccessPolicyTest.php`: `GenerationPolicy::view` true for owner and admin, false for others and for a non-admin with `is_admin` forged in a request (mass-assignment test: posting `is_admin=1` to profile update leaves it false); `admin` gate true only for admins; a throwaway route with `can:admin` is 403 for a user and 200 for an admin; no route accepts a user or entry id for credits.
- [ ] T027 [US6] Test `tests/Feature/Security/RouteMiddlewareTest.php`: iterate `Route::getRoutes()`; every route not in an explicit public allow-list (`/`, login, register, password reset, verification links, `/up`, passkey endpoints, webhook route when 004 exists) has `auth`; routes named `estimate`, `credits*`, `generations*` also have `verified` and a `throttle:*` where they mutate.
_Superseded by rulings B3/B6 (ADR 0001)._
- [ ] T028 [US6] Register `Gate::define('admin', ...)` in `AppServiceProvider`; fix any route the test flags. Make T026-T027 green.

## Phase 9: Headers, cookies, secrets (US7)

- [ ] T029 [US7] Test `tests/Feature/Security/SecurityHeadersTest.php`: `/`, `/login`, an authenticated page, a 404, a 422 JSON and an Inertia XHR each carry CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`; no HSTS locally; with `app()->detectEnvironment(fn () => 'production')` and `https` server var HSTS present and no `unsafe-eval`, no `unsafe-inline` in `script-src`; nonce in the header equals the nonce on the rendered inline `<script>` and `<style>` and `@vite` tags; with a `public/hot` file (create in the test, remove after) the CSP includes the dev origin, without it it does not; `frame-ancestors 'none'`.
- [ ] T030 [US7] Create `app/Http/Middleware/SecurityHeaders.php`, append to `web` in `bootstrap/app.php`, add the nonce attribute to inline script and style in `resources/views/app.blade.php`. Make T029 green.
- [ ] T031 [US7] Manual check, recorded in the PR notes: `npm run dev` and `npm run build` + Herd, open `/`, register, dashboard, credits, settings/security (passkey prompt), toggle dark mode; browser console has zero CSP violations; confirm the `@fonts` origin and add it to `font-src` only if remote; confirm bucket host config key for `img-src` (005 supplies it; until then `self` and `data:`).
- [ ] T032 [US7] Test `tests/Feature/Security/ProductionConfigTest.php`: with production env the resolved config has `session.secure` true, `session.http_only` true, `session.same_site` `lax`, `session.encrypt` true, `app.debug` false; `.env.example` documents the production values (`SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`). Edit `config/session.php` defaults (secure defaults to `app()->isProduction()`; encrypt likewise) and `.env.example`.
- [ ] T033 [US7] Test `tests/Feature/Security/SecretHygieneTest.php`: set a recognisable key and webhook secret in config; fake Pixelforge returning 500 and a connection failure; run `SubmitGeneration`; assert `Log::spy`/log file, exception messages and `Inertia` shared props and `/credits` props contain neither secret; assert `HandleInertiaRequests::share` keys equal an allow-list. Fix any leak found (expected none; 003 T033 already greps).

## Phase 10: Password change (US8)

- [ ] T034 [US8] Test `tests/Feature/Security/PasswordChangeTest.php`: two sessions rows for the user plus one for another user; `PUT settings/password` with the correct current password deletes the user's other session row, keeps the current and the other user's, clears `remember_token`; wrong current password changes nothing and deletes nothing; 2FA secret and passkeys remain; 7th attempt in a minute is 429.
_Superseded by rulings B3/B6 (ADR 0001)._
- [ ] T035 [US8] Edit `SecurityController::update` to call `revokeSessions(except: $request->session()->getId())` after the update. Make T034 green.

## Phase 11: SECURITY.md (US9)

- [ ] T036 [US9] Test `tests/Feature/Security/SecurityDocTest.php`: file exists; contains "aligned with" and the 27001:2022 Annex A table header; does not match `/\b(is|are|fully)\s+(compliant|certified)\b/i`; each table row's code path column names a file that exists (parse backticked paths); contains the strings "email change revokes", "password required to change email", and "Known limits".
- [ ] T037 [US9] Write `SECURITY.md` (sections in plan; mapping rows: 5.15 and 8.3 policies and gate; 5.17 and 8.5 password rules, uncompromised check in production, 2FA, passkeys, session revocation; 8.2 admin gate; 8.8 `composer audit` and `npm audit` in the gate; 8.12 secrets in env only and never logged; 8.15 audit log of money and admin actions; 8.9 and 8.24 secure cookies, HSTS, headers; 8.25 and 8.28 TDD, static analysis level 7; 5.34 anonymization keeps ledger; 8.20 and 8.26 throttles and CSP). Add the second-factor recommendation and the known limits. Link from `README.md`. Make T036 green.
_Superseded by rulings B3/B6 (ADR 0001)._

## Phase 12: Polish

- [ ] T038 Float and money self-check: `grep -nE "float|\(float\)|round\(|ceil\(|floor\(|number_format" app/Credits app/Listeners app/Http/Controllers/CreditController.php` returns nothing; amounts only integers.
- [ ] T039 Secret self-check: `grep -rn "api_key\|webhook_secret\|services.pixelforge" app` shows only the client and the webhook verifier reads; no `Log::` argument includes a request header bag or config secret.
- [ ] T040 SOLID review: ledger is the only class touching `credit_entries` (grep `credit_entries\|CreditEntry::` outside `app/Credits` and tests, migration, factory); applier holds no ledger code; controller thin; no duplicated money strings; refactor if needed.
- [ ] T041 Run `composer quality-gate` (Pest, Pint, Larastan, vue-tsc, audits) green on `pixelforge_test_006`; run `npm run build` before `vue-tsc` (Wayfinder routes regenerate).
- [ ] T042 Commit as `feat(credits): ...` and `feat(security): ...` per phase group; no push.

## Dependencies

T002-T003 independent. T004-T007 need T003. T008-T010 need T006. T011-T012 need T010. T013-T017 need T010 and 003's `CreateGeneration`. T018-T021 need T010, T017, 003's applier. T022-T023 need T010. T024-T025 need T010, T023. T026-T028 need 003's policy. T029-T033 independent of ledger (T033 needs 003's job). T034-T035 independent. T036-T037 need all controls named (run last). T038-T042 last.

## Coverage

US1: T002-T012. US2: T013-T017. US3: T008-T010, T018-T021. US4: T022-T023. US5: T024-T025. US6: T026-T028. US7: T029-T033. US8: T034-T035. US9: T036-T037. FR-001/002/003: T004-T006. FR-004: T008-T010. FR-005: T002-T003. FR-006: T011-T012 (reviewer in 007). FR-007/008: T013-T017. FR-009/010: T018-T020. FR-011: T021. FR-012: T022-T023. FR-013: T024-T025. FR-014: T026-T028. FR-015/016: T029-T031. FR-017: T022-T023. FR-018: T034-T035. FR-019: T033, T039. FR-020: T036-T037. FR-021: T040 and review.
