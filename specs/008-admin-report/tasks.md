# Tasks: Admin Report

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md)
**Order**: TDD. Each test task is written and seen red before its implementation task. `[P]` = independent files. Run `DB_DATABASE=pixelforge_test_008 ./vendor/bin/pest <path>` per task; finish with `npm run build` and `DB_DATABASE=pixelforge_test_008 composer quality-gate`. Prerequisites: 001-006 on `main` (this branch); the Modern HUD branch merged before T026 (PHP tasks T001-T025 do not need it).

## Phase 0: Setup

- [ ] T001 Create database `pixelforge_test_008` (`createdb`); confirm Pest runs on it via the `DB_DATABASE` override; confirm `Gate::define('admin')`, `Generation` factory states (succeeded, failed) and `User::anonymize()` exist. No tracked file changes.

## Phase 1: Money helpers (US1)

- [ ] T002 [P] [US1] Test `tests/Unit/Money/NanodollarsUsdTest.php`: `parseUsd('0.169080000')` = 169080000; `'0.000000001'` = 1; `'12.5'` = 12500000000; `'0'` and `'0.000000000'` = 0; rejects `'-1.000000000'`, `'1e-9'`, `'1.0000000001'` (10 decimals), `''`, `'abc'`, `' 1.0'`; huge value over PHP_INT_MAX throws; `formatNano(-1)` = `-0.000000001`, `0` = `0.000000000`, `-1_500_000_000` = `-1.500000000`; use the named `Charge::NANO_PER_CENT` constant (10000000), without a conversion helper or `formatSigned`.
- [ ] T003 [US1] Edit `Nanodollars` (`parseUsd`, sign-safe `formatNano`) and `Charge` (`NANO_PER_CENT`). Make T002 green.

## Phase 2: PixelforgeClient::usage (US1)

- [ ] T004 [US1] Test `tests/Feature/Pixelforge/UsageClientTest.php` with `Http::fake`: one request to `{base}/usage` with `start_date`, `end_date`, bearer key, accepts JSON; response with two days returns `['2026-11-01' => 169080000, '2026-11-02' => 0]` (days with zeros included); a validated 92-day range makes exactly 1 call; no chunking code or chunking test; 401 `invalid_api_key`, 422 `date_range_too_long` and 429 with `Retry-After: 7` throw `PixelforgeRejected` (code mapped, retry seconds 7); 500, 503 without a known code, connection failure and a malformed body (not JSON, missing `data`, `cost_usd` not a 9-decimal string, date outside range) throw `OutcomeUnknown`; the API key never appears in any exception message.
- [ ] T005 [US1] Add `usage()` to `PixelforgeClient` (reuse the error mapping used by `find()`; extract a private helper only if it removes duplication). Make T004 green; `find`/`create` tests unchanged.

## Phase 3: AdminReport queries (US1, US2)

- [ ] T006 [US1] Test `tests/Feature/Reports/DailyReportTest.php` with fixed fixtures: (a) 13,760,000 nano / 2 cents and 4,000,000 nano / 1 cent on 2026-11-01 give 2 generations, charged 3, provider 17,760,000, profit `3 x 10,000,000 - 17,760,000` = 12,240,000; (b) completed 2026-11-01 23:59:59 UTC lands on 11-01 and 2026-11-02 00:00:00 UTC on 11-02, also when `config(['app.timezone' => 'America/Guatemala'])` and `DB::statement("SET TIME ZONE 'Asia/Tokyo'")`; (c) a failed row (cost 0, charged 0) adds 0 to everything including the count; queued, processing and unconfirmed rows add 0; (d) every day in the range has a row ascending, empty days all zero; (e) rows outside the range (one second before start, exactly end+1 00:00Z) excluded; (f) total row equals the sum of rows and equals a direct `SUM` of succeeded rows in the range; (g) all numeric cells are PHP ints.
- [ ] T007 [US1] Test reported cost in the same file: usage map equal to our cost gives `difference_nano` 0 on every day (match); usage +1 nano gives `difference_nano` 1; usage -1 gives -1; usage map `null` gives `reported_nano` and `difference_nano` null on every row and total; a missing day makes that day and the range reported/difference totals null, with `usage_available` false; other returned days remain comparable; total reported is the sum only when all days exist, and difference total = reported total - provider total; daily mismatches with a matching complete range total read "possible midnight shift"; an empty day with usage 0 is a match.
- [ ] T008 [US2] Test `tests/Feature/Reports/UserReportTest.php`: users A, B, anonymized C (`User::anonymize()` after generations) and D with only failed rows; rows for A, B, C only, ordered charged desc then user id (tie broken by id); C label `Deleted user` and email null; A and B carry real name and email; per-row sums exact; total row equals the daily total row for the same range (generations, charged, provider, profit); a range with no spend returns zero rows and a zero total row.
- [ ] T009 [US1] Create `app/Reports/AdminReport.php` (`build`, one grouped generations query by user and UTC day plus one users lookup, PHP regrouping, zero-fill, totals and money labels) using `Charge::NANO_PER_CENT`. Make T006-T008 green. Fix any `SUM` bigint-as-string cast issue with `(int)`.

## Phase 4: Range validation and access (US3)

- [ ] T010 [P] [US3] Test `tests/Feature/Reports/ReportAccessTest.php` (the policy test): guest -> redirect to login for report and export; regular user -> 403 on both and `Http::assertNothingSent()`; admin -> 200; admin with `is_admin` toggled false mid-test -> 403; `$user->is_admin = true` via mass-assignment attempt in a profile update remains false (reuses 006 pattern, one assertion); route list contains `admin.report` and `admin.report.export` with middleware `auth`, `can:admin` and `throttle:report`; 11th report or export request in a minute is 429 with no extra usage call; the 10/minute budget is shared across both routes per user, independent between admins, and resets after a minute.
- [ ] T011 [P] [US3] Test `tests/Feature/Reports/ReportRangeTest.php` (`Carbon::setTestNow('2026-11-30 10:00:00 UTC')`): no query -> range 2026-11-24 to 2026-11-30 (7 rows, today included); explicit 92-day range renders; 93 days -> validation error on `end`, no rows, `Http::assertNothingSent()`; `end` before `start`, missing one of the two, `2026-13-01`, `30-11-2026`, `end` 2026-12-01 (future) all fail the same way; `start == end` gives one row; error message mentions 92 days; JSON (`Accept: application/json`) returns 422.
- [ ] T012 [US3] Create `ReportRangeRequest`, `AdminReportController` skeleton (`index` renders `admin/Report` with range only at this point), routes, the `report` limiter, and the `can:admin` gate use. Make T010-T011 green.

## Phase 5: Page data with uncached usage (US1, US2)

- [ ] T013 [US1] Test `tests/Feature/Reports/ReportPageTest.php` with `assertInertia` and `Http::fake` `/usage`: component `admin/Report`; props `range` (`start`, `end`, `days`), `daily.rows` and `daily.total`, `users.rows` and `users.total`, `usage_available` true; money props include integers (cents, nano) and pre-formatted `*_label` strings so PHP is the only formatter (tests assert exact text); with usage equal to ours every row has `comparison` set to `match`; with one day off by 1 nano the row's difference label is `+0.000000001`; 429, 500, 401 and connection failure each give 200, `usage_available` false, null reported labels, report numbers still correct.
- [ ] T014 [US1] Test fresh usage in the same file: two page requests with the same range make two usage calls; failed calls are retried on the next request; a missing usage day makes that day and range comparison unavailable, with `usage_available` false; missing API key and any usage failure leave report and daily export at 200 with local money intact; secrets appear in neither payload nor logs.
- [ ] T015 [US1] Wire `AdminReportController::index` to `AdminReport::build`, which formats labels once using `Charge::formatCents` and `Nanodollars::formatNano`. Private `usage()` makes one uncached call and returns null on any `Throwable`, including missing API configuration. Make T013-T014 green.

## Phase 6: CSV export (US4)

- [ ] T016 [US4] Test `tests/Feature/Reports/ReportExportTest.php`: `table=daily` -> 200, `Content-Type: text/csv; charset=UTF-8`, `Content-Disposition` attachment `pixelforge-report-daily-2026-11-24_2026-11-30.csv`; exact body for a fixed fixture: header `date,generations,charged_cents,charged_usd,provider_cost_usd,profit_usd,pixelforge_cost_usd,difference_usd`, one row per day, final `total` row; usage down -> last two columns empty and still 200; `table=users` -> header `user_id,name,email,generations,charged_cents,charged_usd,provider_cost_usd,profit_usd`, rows ordered as the page, anonymized row `Deleted user` with empty email, `total` row; names `=cmd`, `+1`, `-1`, `@x` are prefixed with `'`, a name with a comma, quote and newline is quoted per RFC 4180; invalid `table` -> 422; invalid or 93-day range -> validation failure; non-admin 403 and nothing sent; response is a `StreamedResponse`.
- [ ] T017 [US4] Add `AdminReportController::export` using `response()->streamDownload` and `fputcsv` (a private `csvCell()` for the injection guard). Make T016 green.

## Phase 7: Shared prop and sidebar (US3)

- [ ] T018 [P] [US3] Test `tests/Feature/Reports/SidebarVisibilityTest.php`: Inertia shared `auth.user.is_admin` is true for an admin and false for a regular user on `/generate`; no other new keys leak (allow-list from 006 unchanged except `is_admin` present). If the 006 allow-list test fails, update it and note the reason.
- [ ] T019 [US3] If T018 is red, expose `is_admin` in `HandleInertiaRequests::share`; add the type to `resources/js/types`. Make T018 green.

## Phase 8: Vue page (US1-US4)

- [ ] T020 [US1] Create `resources/js/pages/admin/Report.vue` with the workspace heading, `hud-panel` surfaces, `money` utility, existing `Button`, `Input` and `Label` components; range form (two `<input type="date" max=today>` plus Apply, GET with `router.get`, preserves state); a UTC note and usage note ("Pixelforge is checked on each request"); daily table (caption "Daily report, UTC days", `scope="col"`, right-aligned tabular numerals, empty days dimmed text but still present, total row as `<tfoot>`); per-user table with the same columns minus Pixelforge; match cell "✓ match" (icon plus text) or the signed difference with `title` and visually hidden text "differs from Pixelforge by ..."; "unavailable" text with an explanatory line when `usage_available` is false; two export links (`table=daily|users`, current range, `download`); responsive: tables scroll inside their own region with focusable `tabindex="0"` wrapper and label; no animation on money cells; reuse existing panel motion with `prefers-reduced-motion` support.
- [ ] T021 [US3] Edit `AppSidebar.vue`: add the "Report" item (icon `BarChart3`), shown only when `auth.user.is_admin`; keep Generate, History, Credits order, Report last.
- [ ] T022 `npm run build` (regenerates Wayfinder routes), then `vue-tsc`; fix types. Lint with the project formatter.
- [ ] T023 Manual check recorded in the PR notes: admin on `pixelforge.test` with seeded generations on and around UTC midnight, dark and light themes, keyboard (tab through range, tables, export), 375px width, reduced motion on; live-provider comparison is deferred; never read `.env` for this round.

## Phase 9: Polish

- [ ] T024 Float and money self-check: `grep -nE "float|\(float\)|round\(|ceil\(|floor\(|number_format|toFixed|parseFloat" app/Reports app/Http/Controllers/AdminReportController.php resources/js/pages/admin/Report.vue` returns nothing; `(int)` casts only.
- [ ] T025 SOLID and ponytail review: `AdminReport` is the only place with the report SQL; controller thin; client method holds no cache or formatting; no interface, repository or new package; no duplicated money strings (formatters reused); refactor if needed.
- [ ] T026 Use the already merged Modern HUD tokens; run `composer quality-gate` (Pest, Pint, Larastan, vue-tsc, audits) green on `pixelforge_test_008`.
- [ ] T027 Update `README.md` with a short "Admin report" section and `SECURITY.md` access-control row (report is admin-only, read-only); leave changes uncommitted for review; no commit, push, stash or reset in this round.

## Round 2 settlement regression coverage

- F1: Change the missing succeeded timestamp test from "throws" to "settles with warning" intentionally. Through SubmitGeneration (including expired submitting work) and CatchUp, assert succeeded status, exact provider cost, charge ledger settlement, local fallback time and a warning containing only the generation id. Keep provider-time coverage when present. Missing usage or rates must still throw and roll back.
- Boundary: Include a generation at range start `00:00:00Z`, exclude the preceding second and end+1 midnight, even with a non-UTC database time zone.
- Shrinks: Use `+=` on zero-filled daily totals. Use `Nanodollars::parseUsd` as the sole USD parser in `PixelforgeClient::usage`, without a duplicate USD regex; retain the existing nine-decimal response contract.

## Dependencies

T002-T003 first. T004-T005 need T003. T006-T009 need T003 and 003's factories. T010-T012 independent of T009 except the controller skeleton. T013-T015 need T005, T009, T012. T016-T017 need T015. T018-T019 independent. T020-T023 need T015, T017, T019 and the HUD merge for final styling. T024-T027 last.

## Coverage

US1: T002-T009, T013-T015, T020. US2: T008-T009, T013, T020. US3: T010-T012, T018-T021. US4: T016-T017, T020. FR-001/002/003/004/005/006: T006, T009. FR-007: T002-T005, T007. FR-008: T004-T005. FR-009: T014-T015. FR-010: T013-T015. FR-011/012: T008-T009. FR-013: T010, T012, T018-T021. FR-014: T011-T012. FR-015: T016-T017. FR-016: T010, T012. FR-017: T020-T023. FR-018: T025.
