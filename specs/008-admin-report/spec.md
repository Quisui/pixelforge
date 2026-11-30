_Parked: built and reviewed, kept on branch 008-admin-report; removed from main by owner decision 2026-11-30 to keep the submission lean._

# Feature Specification: Admin Report

**Feature Branch**: `008-admin-report`

**Created**: 2026-11-30

**Status**: Draft

**Input**: User description: "Assessment stretch: an admin report per day and per user of credit spend (what users were charged), provider costs (what Pixelforge charged us) and profit. The provider costs should match what Pixelforge reports in GET /v1/usage. Admin only, date range (default last 7 days, max 92), daily table with a Pixelforge cross-check column, per-user table, totals, CSV export."

## Glossary

(Terms from 001 to 006 apply: Generation, Charge, Nanodollars, Ledger, Admin gate.)

- **Charged**: `generations.charged_cents`, what the user paid (whole cents, ceil(cost x 1.25)).
- **Provider cost**: `generations.provider_cost_nano`, what Pixelforge billed us (integer nanodollars).
- **Profit**: charged converted to nanodollars (1 cent = 10,000,000 nano) minus provider cost. Exact integer; shown as a 9-decimal dollar string.
- **Report day**: the UTC calendar day of `completed_at`. Use the provider completion time when present. If a succeeded snapshot omits it, settle with local `now()` and log a warning containing only the generation id; never leave billed work unsettled.
- **Reported cost**: the `cost_usd` Pixelforge returns for a UTC day from `GET /v1/usage`, parsed into nanodollars.
- **Difference**: reported cost minus our provider cost for the same day, signed, exact.
- **Unavailable**: the state shown in place of the reported cost when `/v1/usage` could not be read or omitted that day.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Admin sees daily money and the Pixelforge cross-check (Priority: P1)

The admin opens Report and sees, for each UTC day in the range (default last 7 days, ending today), how many generations succeeded, what users were charged, what Pixelforge billed us, the profit, and what `/v1/usage` says for that day, with a check mark when it equals our figure or the exact difference when it does not. A totals row closes the table.

**Why this priority**: this is the assessment's stretch requirement and the constitution's rule that provider cost MUST match `/v1/usage` exactly; the report is where that is proven.

**Independent Test**: Pest feature tests on Postgres with fixed generation fixtures and `Http::fake` for `/v1/usage`; assert exact strings.

**Acceptance Scenarios**:

1. **Given** two succeeded generations completing on 2026-11-01 (UTC) with provider cost 13,760,000 nano and 4,000,000 nano and charges 2 and 1 cents, **Then** that day shows 2 generations, charged `$0.03`, provider cost `0.017760000`, profit `0.012240000`.
2. **Given** a generation completing at 2026-11-01 23:59:59 UTC and another at 2026-11-02 00:00:00 UTC, **Then** they land on 11-01 and 11-02 respectively, even if the app or the viewer's time zone differs.
3. **Given** a failed generation completed on a day, **Then** it adds nothing to that day (0 generations, 0 charged, 0 cost). Queued, processing and unconfirmed rows (no `completed_at`) are never counted.
4. **Given** every day in the range, **Then** each day has a row, including days with no generations (all zeros, and a reported cost of zero is a match).
5. **Given** `/v1/usage` returns exactly our provider cost for a day, **Then** the row shows "✓ match"; **Given** it returns 0.000000001 more or less, **Then** the row shows the signed difference as an exact 9-decimal dollar string (`+0.000000001` / `-0.000000001`).
6. **Given** `/v1/usage` fails (timeout, 401, 429, 5xx, malformed body), **Then** the reported-cost cells show "unavailable", the rest of the report renders normally, and the page still returns 200.
7. **Given** a day without a row in the response (should not happen), **Then** that day and the range reported-cost and difference totals are unavailable, not zero or partial totals; `usage_available` is false. Other returned days remain comparable. A daily mismatch is labelled "possible midnight shift" only when the complete range total matches local provider cost.

---

### User Story 2 - Admin sees the same money per user (Priority: P1)

Below the daily table the admin sees one row per user who had a succeeded generation in the range: name and email, generations, charged, provider cost, profit, with a totals row. Anonymized users show as "Deleted user" with no email.

**Why this priority**: the assessment asks "per day and per user".

**Independent Test**: fixtures for three users (one anonymized) across the range; assert rows, order and totals.

**Acceptance Scenarios**:

1. **Given** users A, B and an anonymized user C with succeeded generations in the range, **Then** three rows appear ordered by charged descending then user id; C reads "Deleted user" and shows no email.
2. **Given** a user with only failed generations or none in the range, **Then** no row for that user.
3. **Given** the same range, **Then** the per-user totals row equals the daily totals row (generations, charged, provider cost, profit).
4. **Given** the per-user table, **Then** it has no reported-cost column (`/v1/usage` is per API key, not per user).

---

### User Story 3 - Only admins, with a bounded range (Priority: P1)

**Why this priority**: the report exposes every user's spend; the range limit protects the page and matches the Pixelforge cap.

**Independent Test**: requests as guest, regular user and admin; requests with valid and invalid ranges.

**Acceptance Scenarios**:

1. **Given** a guest, **Then** the report and its CSV redirect to login; **Given** a signed-in non-admin, **Then** both return 403 and no `/v1/usage` call is made.
2. **Given** an admin and no query, **Then** the range is the last 7 UTC days ending today (7 rows).
3. **Given** `start` and `end` of exactly 92 inclusive days, **Then** the report renders; **Given** 93 days, **Then** validation fails with an error on `end` ("at most 92 days"), nothing is queried and no HTTP call is made.
4. **Given** a missing, malformed, reversed (`end` before `start`) or future (`end` after today UTC) date, **Then** validation fails the same way.
5. **Given** a signed-in admin, **Then** the sidebar shows a "Report" link; **Given** a non-admin, **Then** the link is absent and the route is still 403.

---

### User Story 4 - Admin exports CSV (Priority: P2)

**Why this priority**: decided in round 2; accountants and graders can diff the numbers outside the page.

**Independent Test**: download both files and assert exact bytes.

**Acceptance Scenarios**:

1. **Given** a range, **When** the admin downloads the daily CSV, **Then** it is a streamed `text/csv` attachment with a header row and one row per day plus a final `total` row, with the same values as the page.
2. **Given** the per-user download, **Then** one row per user plus `total`; the user name and email are included; an anonymized user has `Deleted user` and an empty email.
3. **Given** a name or email starting with `=`, `+`, `-` or `@`, **Then** the cell is prefixed with `'` (CSV formula injection).
4. **Given** `/v1/usage` is unavailable, **Then** the reported-cost and difference cells are empty and the download still succeeds.
5. **Given** a non-admin or an invalid range, **Then** the same 403 or validation failure as the page.

### Edge Cases

- A succeeded generation always has `completed_at`, `provider_cost_nano` and `charged_cents` (database check from 003), so sums never meet NULL.
- A day where Pixelforge billed generations we never created with this key (for example someone calling the API with the same key by hand) shows a nonzero difference. That is the cross-check doing its job, not a bug.
- Profit is never negative with the 1.25 rule; the formatter is still sign-safe because the difference column can be negative.
- Usage is fetched once per page load or daily export, without caching. A generation completing between the local query and provider response may show a transient difference. Per-user CSV exports make no usage request.
- Anonymized users keep their generations (001), so their money stays in totals.

## Requirements *(mandatory)*

- **FR-001**: Report data MUST be read from `generations` only; no stored aggregates, no new table, no migration.
- **FR-002**: Only `status = succeeded` rows count; failed and in-flight rows contribute zero to every column.
- **FR-003**: Rows MUST be grouped by the UTC date of `completed_at` (`(completed_at AT TIME ZONE 'UTC')::date`), independent of the app time zone.
- **FR-004**: All sums MUST be integers (`SUM` of bigint in SQL, cast to int in PHP). No float, `round`, `number_format` or decimal cast anywhere in the report path.
- **FR-005**: Provider cost and profit MUST be displayed as exact 9-decimal dollar strings via `Nanodollars`; charged MUST be displayed in dollars via `Charge::formatCents`; profit = `charged_cents x 10,000,000 - provider_cost_nano`.
- **FR-006**: The daily table MUST list every UTC day in the range, ascending, including empty days.
- **FR-007**: The reported cost per day MUST come from `GET /v1/usage` through `PixelforgeClient::usage(start, end)`, parsing `cost_usd` into nanodollars exactly (no float), and the difference MUST be computed in nanodollars.
- **FR-008**: `usage()` MUST make one request for the validated range of at most 92 inclusive days, without chunking. It MUST send `start_date` and `end_date` as `YYYY-MM-DD` with the bearer key from config and a timeout.
- **FR-009**: The `/v1/usage` result MUST NOT be cached. Each page load and daily CSV export fetches it anew; per-user CSV exports skip it. No manual refresh button.
- **FR-010**: Any `/v1/usage` failure, including missing API configuration, MUST degrade to "unavailable" for the reported-cost cells; the report MUST still render and the key MUST NOT appear in output or logs.
- **FR-011**: The per-user table MUST show one row per user with at least one succeeded generation in the range, anonymized users as "Deleted user" without email, ordered by charged desc then user id.
- **FR-012**: Both tables MUST end with a totals row; totals of the two tables MUST agree.
- **FR-013**: The report and CSV MUST be admin-only through the existing `admin` gate (`can:admin`), with 403 for non-admins and login redirect for guests; the sidebar link is shown only to admins.
- **FR-014**: The range MUST default to the last 7 UTC days ending today; `start` and `end` are inclusive `YYYY-MM-DD` UTC dates; at most 92 days; `end` not after today UTC; invalid ranges fail validation before any query or HTTP call.
- **FR-015**: CSV export MUST use a streamed download without a package, one file per table (`table=daily|users`), exact money strings, cents as integers, and formula-injection protection for text cells.
- **FR-016**: Report and both CSV exports MUST share the `report` throttle of 10 requests per minute per user. The 11th request returns 429 before queries or any additional `/v1/usage` call.
- **FR-017**: The page MUST use the existing components and design tokens of the merged Modern HUD theme (no new theme or package). Money never animates or glows; the match state is text plus icon, not colour alone; tables have captions and header scopes; no scroll trap on narrow screens.
- **FR-018 (negative scope)**: no repository or interface layers, no reports table or materialized view, no scheduled job, no chart, no per-API-key breakdown, no package.

### Key Entities

- **Report row**: `{date | user, generations, charged_cents, provider_nano, profit_nano}`; daily rows add `reported_nano|null` and `difference_nano|null`. Plain arrays with typed shapes, no model.
- No new persistent entity.

## Success Criteria *(mandatory)*

- **SC-001**: With fixed fixtures every cell equals the hand-computed string (charged, provider cost, profit, difference) with exact equality tests.
- **SC-002**: A generation completing 1 second before and 0 seconds after UTC midnight appears on different days; a failed row adds exactly 0.
- **SC-003**: With `/v1/usage` faked to equal our cost the match count equals the day count; one nano of drift shows exactly `+0.000000001` or `-0.000000001`.
- **SC-004**: 93 days is rejected with no query and no HTTP call; 92 days renders.
- **SC-005**: A non-admin gets 403 on both endpoints and the sidebar link is absent for them; a failing `/v1/usage` still returns 200 with "unavailable".
- **SC-006**: Two page loads make two `/v1/usage` requests. The 11th report or export request within a minute returns 429 without another usage call.
- **SC-007**: `composer quality-gate` is green on `pixelforge_test_008`.

## Assumptions

- 001 to 006 are merged to `main`; the Modern HUD theme branch (`005b-retro-hud`) merges before this branch ships, and the Vue page is built with its components and tokens (read `.impeccable/direction-contract.md` v4). The PHP side does not depend on the theme and can be built first.
- `is_admin` is already part of the serialized `auth.user` shared prop (it is not hidden); the sidebar reads it. If a test shows it is not, the plan adds it explicitly.
- Our API key is the only key used for generations, so the report across all users should equal `/v1/usage` for that key.
- Time is shown in UTC on this page (billing days are UTC); the page says so.
- `AdminReport::build` uses one grouped generations query by user and UTC day, plus one users lookup; PHP regroups the rows and formats all money labels. Vue performs no money math.

## Out of Scope

- Real accounting, refunds, taxes, per-model or per-token-type breakdowns, charts, scheduled or emailed reports, per-key usage, date presets beyond the default, pagination of the user table (see Binding decisions), audit log of report views (read-only, no money moved).

## Binding decisions

1. **CSV shape**: two downloads (`table=daily|users`).
2. **Future `end`**: rejected by validation.
3. **User table size**: no pagination at take-home scale.
4. **Usage freshness**: no cache, no chunking, no manual refresh; one usage call per page load or daily export, protected by the shared per-user throttle.
5. **Profit column format**: exact 9 decimals, same as provider cost; charged shows cents. PHP formats labels once.
