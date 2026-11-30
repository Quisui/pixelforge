# Research: Admin Report

| Question | Decision | Why |
|---|---|---|
| Source of daily numbers | SQL aggregate on `generations` where `status='succeeded'`, grouped by `(completed_at AT TIME ZONE 'UTC')::date` | Data already exact (`provider_cost_nano`, `charged_cents`); no table or job to keep in sync. `completed_at` is `timestamptz` (003 migration), so the cast is correct in any session time zone. |
| Which day a generation counts on | UTC day of completion | Matches `/v1/usage` rule "counted on the UTC day a generation completed". |
| Range filter | `completed_at >= start 00:00Z AND completed_at < (end+1) 00:00Z` | Uses an index-friendly half-open interval; no per-row cast in WHERE. Existing indexes are on `(user_id, created_at)`; at take-home scale a scan is fine (ponytail: add `(completed_at)` index only if the report is slow). |
| Money arithmetic | integer nanodollars; cents x 10,000,000 | Exact; 1 cent = 10^7 nano. Profit and difference are integer subtraction. |
| Parsing `cost_usd` | New `Nanodollars::parseUsd(string)`: `^\d+\.\d{9}$` (accept 1-9 decimals) to int | The docs promise 9-decimal exact strings; the existing `parseRate` allows 3 decimals only, so a sibling method; no float. |
| Formatting negatives | New `Nanodollars::formatSigned(int)` for the difference | `formatNano` is for non-negative values; the difference can be negative. |
| `/v1/usage` access | `PixelforgeClient::usage(CarbonImmutable $start, CarbonImmutable $end): array<string,int>` (date to nano) | Client already owns auth, base URL, timeout and error mapping; Http::fake works. |
| Chunking | Loop in `usage()` over windows of 92 days | Owner decision. Cheap and correct for any caller; the report itself caps at 92 so it triggers only in a unit test. |
| Errors from usage | `OutcomeUnknown` (network, 5xx, bad body) and `PixelforgeRejected` (4xx incl. 401, 429, 422), both caught in the controller | Reuses existing exceptions, branches on `error.code` through the existing mapper; no new class. The report does not wait or retry on 429 (60/min limit, our traffic is 1 call per 5 min). |
| Caching | `Cache::remember("pixelforge.usage.{start}.{end}", 300, ...)` around the client call in the controller/report | Page stays fast; exceptions bypass the cache so failures are not stored. Default cache store is fine (database/array in tests). |
| Per-user grouping | `GROUP BY user_id` joined to `users`; anonymized shown by `anonymized_at IS NOT NULL` | Same filter and sums as daily so totals match. |
| CSV | `response()->streamDownload` with `fputcsv` to `php://output`, no package; one file per table | Framework feature; formula injection guard on text cells. |
| Authorization | Route middleware `can:admin` (existing `Gate::define('admin')` from 006) | No new policy class: there is no model to authorize. The test asserts 403 for non-admins. |
| Throttle | New limiter `report` 20/min per user | Constitution VI; export streams a query. |
| UI | Inertia page `admin/Report.vue`, existing `Card`, `Badge`, `Button`, `Input`, `Heading`, a plain semantic `<table>` with token classes; native `<input type="date">` | Ponytail: no table component or date-picker library. Look follows the HUD contract v4: glass panels, hairline, flicker-in on mount; money plain tabular numerals, no motion or glow. |
| Sidebar | `AppSidebar.vue` adds `{ title: 'Report', href: report(), icon: BarChart3 }` when `auth.user.is_admin` | `is_admin` rides the shared user prop. |
