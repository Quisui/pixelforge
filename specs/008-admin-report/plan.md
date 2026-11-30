# Implementation Plan: Admin Report

**Branch**: `008-admin-report` | **Date**: 2026-11-30 | **Spec**: [spec.md](spec.md)

## Summary

One read-only report class (two methods), one new client method, two small money helpers, one invokable-style controller with two actions, one form request, one Inertia page, one sidebar link. No migration, no package, no interface or repository. The report class owns the SQL and the arithmetic; the controller only validates, fetches (cached) usage and renders or streams.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44, Vue 3 + Inertia, Pest on Postgres 17.
**Uses**: `Generation`, `User`, `Gate::define('admin')` (006), `Nanodollars`, `Charge`, `PixelforgeClient`, `OutcomeUnknown`, `PixelforgeRejected`.
**Testing**: `DB_DATABASE=pixelforge_test_008 ./vendor/bin/pest <path>`; `Http::fake` for `/v1/usage`; fixed fixtures with `Carbon::setTestNow` not needed (rows carry explicit `completed_at`; "today" pinned for the default range).
**Constraints**: integers only, UTC days, exact strings.
**Scale/Scope**: about 8 PHP files, 1 page, about 40 tests.

## Constitution Check

| Principle | Status |
|---|---|
| I Money correctness | Report sums stored integers; reported cost parsed from the 9-decimal string into nano; difference is integer subtraction; no float or number_format. The page is the standing proof that provider cost equals `/v1/usage`. |
| II Idempotency | Read-only; nothing to replay. |
| III Resilience | `/v1/usage` errors degrade to "unavailable", branch on the mapped error code, never on message text; timeout set; failures not cached; no secret in output. |
| IV Test-first | Every task is test then code; money, midnight boundary, mismatch and range limits each have exact-value tests. |
| V Simplicity | One report class, no interface or repository, no new package, native date inputs, plain table; chunking kept only because the owner asked (documented). |
| VI Security | `can:admin` on both routes, 403 test, throttle, CSV formula-injection guard, no secrets. No audit entry: read-only, no money or state moved (noted, not a deviation). |
| VII UX clarity | Exact figures as plain text; match state is text plus icon; UTC stated; unavailable explained; captions, keyboard use, light and dark. |
| VIII Theme | Uses the merged Modern HUD components and tokens; original, no new theme. |

No violations. Re-checked after design: unchanged.

## Design

| File | Responsibility |
|---|---|
| `app/Money/Nanodollars.php` (edit) | add `parseUsd(string): int` (exact, 1-9 decimals) and `formatSigned(int): string`. |
| `app/Money/Charge.php` (edit) | add `centsToNano(int): int` (x 10,000,000) so the factor lives once. |
| `app/Pixelforge/PixelforgeClient.php` (edit) | `usage(CarbonImmutable $start, CarbonImmutable $end): array<string,int>`: chunks of at most 92 days, GET `/usage?start_date&end_date`, bearer key, timeout, returns `date => nano`; maps errors like `find()` (`OutcomeUnknown`, `PixelforgeRejected`). |
| `app/Reports/AdminReport.php` | `daily($start, $end, ?array $usage): array` and `perUser($start, $end): array`; shared private `succeeded($start, $end)` query builder; zero-fill, profit, difference, totals. |
| `app/Http/Requests/ReportRangeRequest.php` | `start`, `end` rules, defaults in `prepareForValidation`/accessors (`start()`, `end()` as UTC `CarbonImmutable`), 92-day and not-future rules. |
| `app/Http/Controllers/AdminReportController.php` | `index` (renders), `export` (streams). Both fetch usage through one private `usage()` that wraps `Cache::remember(..., 300)` and returns `null` on `OutcomeUnknown`/`PixelforgeRejected`. |
| `routes/web.php` (edit) | `GET admin/report` (`admin.report`) and `GET admin/report/export` (`admin.report.export`) in `auth`, `can:admin`, `throttle:report`. |
| `app/Providers/AppServiceProvider.php` (edit) | `RateLimiter::for('report', 20/min by user)`. |
| `resources/js/pages/admin/Report.vue` | range form (two `<input type="date">`, GET via Inertia), daily table, per-user table, export links, unavailable notice, UTC note. |
| `resources/js/components/AppSidebar.vue` (edit) | admin-only "Report" item. |
| `resources/js/types` (edit, if needed) | `is_admin` on the shared user type. |

### Flow

`GET admin/report?start&end` -> `ReportRangeRequest` (defaults, limits) -> `AdminReport::daily(start, end, $usage)` where `$usage` is the cached `PixelforgeClient::usage()` map or `null` -> `perUser()` -> `Inertia::render('admin/Report', [range, daily{rows,total}, users{rows,total}, usage_available])`. Export: same data, `streamDownload` writes header, rows, `total`.

### Why not more layers

The only collaborators are the DB and the Pixelforge client (a real test seam through `Http::fake`). An interface over `AdminReport` or a repository would have one implementation and no second consumer.

## Risks

- Usage rate limit (60/min): one call per 5-minute cache window.
- Transient mismatch inside the cache window: page shows its cache age.
- Theme drift: page built after the HUD merge; classes use tokens, not hard-coded colours.
