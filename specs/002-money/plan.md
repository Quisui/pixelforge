# Implementation Plan: Money Core

**Branch**: `002-money` | **Date**: 2026-11-29 | **Spec**: [spec.md](spec.md)

## Summary

Pure integer money code plus one cached pricing fetch and one JSON endpoint. Domain logic lives in small final classes under `app/Money` and `app/Pricing`; the controller is thin; validation rules are a reusable concern for 003. No database, no new packages, no interfaces: `Http::fake` and the container are the test seams.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44
**Primary Dependencies**: framework only (Http client, Cache, FormRequest, RateLimiter); Pest
**Storage**: none (cache store only, for the pricing table)
**Testing**: Pest unit tests (pure math) and feature tests (endpoint, cache) on the Postgres test database
**Target Platform**: Laravel Cloud (cache driver is the app default)
**Project Type**: web application (Laravel + Inertia); this spec adds backend only
**Constraints**: integers only for money; 64-bit ints are safe (cost per generation is about 1 USD = 1e9 nanodollars)
**Scale/Scope**: about 10 small files, about 40 tests

## Constitution Check

| Principle | Status |
|---|---|
| I Money correctness | Core of this spec: integer nanodollars, ceil to cents, failed = 0. The "exactly once" DB constraint belongs to 006 (no tables here). |
| II Idempotency | N/A (pure functions, read-only endpoint). |
| III Resilience | Pricing outage returns 503 JSON; no `Retry-After` needed (read-only, no auth call). |
| IV Test-first | Tasks are ordered test, then code. |
| V Simplicity | No interface with one implementation; no config for the constant 25%; no package added. |
| VI Security | `/estimate` is auth plus throttled; pricing call sends no key. |
| VII UX clarity | Errors name the field; range shown in plain dollars. |
| VIII Theme | N/A. |

No violations. Re-checked after design: unchanged.

## Design

Responsibilities (one reason to change each):

| File | Responsibility |
|---|---|
| `app/Enums/Size.php`, `Quality.php` | string-backed enums; the allowed values and `values()` for validation. |
| `app/Money/Nanodollars.php` | `parseRate(string): int` (nanodollars per token), `chargeCents(int $providerNano, bool $succeeded = true): int`, `formatNano(int): string`, `formatCents(int): string`. Pure static functions; the 25% markup is a private constant (125/100). |
| `app/Money/Rates.php` | readonly value object of four per-token nanodollar prices; `Rates::fromApi(array)` parses the four rate strings. |
| `app/Money/TokenUsage.php` | readonly counts (text, image, output, reasoning); `cost(Rates): int` = Σ tokens x per-token nano. |
| `app/Pricing/PricingTable.php` | readonly: `Rates`, characters per token, variance in basis points, tokens per reference image, output and reasoning tables; `fromApi(array)` validates the payload shape and throws `InvalidPricing`. |
| `app/Pricing/PricingSource.php` | `get(): PricingTable`: `Cache::remember('pixelforge.pricing', 600, ...)` around `Http::get(base_url.'/pricing')`. Throws `PricingUnavailable` on HTTP or shape failure (nothing bad is cached because the closure throws). |
| `app/Pricing/Estimator.php` | `estimate(string $prompt, Size, Quality, int $refImages): Estimate`; depends on `PricingSource`. |
| `app/Pricing/Estimate.php` | readonly min and max nano and cents; `toArray()` including display strings. |
| `app/Concerns/GenerationInputRules.php` | the shared rules array (prompt 1..4000, size and quality enums, `reference_images` max 4); reused by 003's submit request. |
| `app/Http/Requests/EstimateRequest.php` | uses the concern. |
| `app/Http/Controllers/EstimateController.php` | invokable; calls `Estimator`; maps `PricingUnavailable` to 503. |
| `routes/web.php` | `POST /estimate` in `auth` group with `throttle:estimate` (limiter defined in `AppServiceProvider`, 30/min per user). |

Why per-token integers: a rate of "12.50" per 1M tokens is 12,500 nanodollars per token (1e9 / 1e6 = 1,000 nano per token per $1/M), so any rate with at most 3 decimals gives an exact integer per token, and cost is a plain integer multiply with no division. More than 3 decimals would be fractional, so it throws. This makes "exact match with `/v1/usage`" a property of the types.

Charge formula (integers): `cents = intdiv(nano * 125 + 999_999_999, 1_000_000_000)`, i.e. `ceil(nano * 1.25 / 10_000_000)`.

Estimate formula: `t = ceil(mb_strlen(prompt) / charsPerToken)`; `tMin = floor(t * (10000 - bp) / 10000)`, `tMax = ceil(t * (10000 + bp) / 10000)` with `bp = round(variance * 10000)` (integer ops via `intdiv`). Image tokens `refs x 765`. Min uses reasoning min, max uses reasoning max; output is the table value for both. Each bound is a `TokenUsage` passed to the same `cost()` and `chargeCents()` the settlement uses, so estimate and actual share one code path.

## Contract: `POST /estimate`

Request (JSON): `prompt` string 1..4000, `size` Size, `quality` Quality, `reference_images` array of strings, max 4 (optional; only the count is used).

200:
```json
{"min":{"provider_nano":286225000,"provider":"0.286225000","charge_cents":36,"charge":"$0.36"},
 "max":{"provider_nano":373875000,"provider":"0.373875000","charge_cents":47,"charge":"$0.47"}}
```
422 Laravel validation JSON; 401/redirect for guests; 429 throttled; 503 `{"message":"Pricing is temporarily unavailable. Try again shortly."}`.

## Project Structure

```text
specs/002-money/{spec,plan,research,data-model,tasks,analyze}.md, checklists/requirements.md
app/Enums/{Size,Quality}.php
app/Money/{Nanodollars,Rates,TokenUsage}.php
app/Pricing/{PricingTable,PricingSource,Estimator,Estimate}.php (+ exceptions PricingUnavailable)
app/Concerns/GenerationInputRules.php
app/Http/{Requests/EstimateRequest,Controllers/EstimateController}.php
tests/Unit/Money/*, tests/Unit/Pricing/*, tests/Feature/Money/EstimateEndpointTest.php
```

## Complexity Tracking

None. Rejected on purpose: a `PricingClient` interface (one implementation), a `Money` value object with operators (only two arithmetic steps exist), a config for the markup, a BCMath/decimal package.
