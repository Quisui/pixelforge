# Tasks: Money Core

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md)
**Order**: TDD. Each test task is written and seen red before its implementation task. `[P]` = independent files. Run `./vendor/bin/pest <path>` per task; `composer quality-gate` at the end.

## Phase 1: Enums and parsing (US1)

- [ ] T001 [P] [US1] Test `tests/Unit/Enums/SizeQualityTest.php`: cases and string values of `Size` and `Quality`.
- [ ] T002 [P] [US1] Create `app/Enums/Size.php`, `app/Enums/Quality.php` (string-backed, `values()` helper).
- [ ] T003 [US1] Test `tests/Unit/Money/NanodollarsTest.php` for `parseRate`: `"5.00"`=5000, `"12.50"`=12500, `"0.001"`=1, `"7"`=7000; throws on `"5.0001"`, `""`, `"abc"`, `"-1"`, `"1e2"`, `" 5"`.
- [ ] T004 [US1] Create `app/Money/Nanodollars.php` with `parseRate` only (regex `^\d+(\.\d{1,3})?$`, string math, no floats).

## Phase 2: Cost and charge (US1, US2)

- [ ] T005 [US1] Test `tests/Unit/Money/RatesTest.php`: `Rates::fromApi` with the four live strings; missing key throws.
- [ ] T006 [US1] Create `app/Money/Rates.php`.
- [ ] T007 [US1] Test `tests/Unit/Money/TokenUsageTest.php`: worked example usage (115, 1530, 6450, 8000) = 373,875,000; zero usage = 0; frozen-rate example with different rates is unaffected by other rates.
- [ ] T008 [US1] Create `app/Money/TokenUsage.php` with `cost(Rates)`.
- [ ] T009 [US2] Extend `NanodollarsTest`: `chargeCents` for 0 -> 0, 1 -> 1, 8,000,000 -> 1, 8,000,001 -> 2, 373,875,000 -> 47, failed with any cost -> 0.
- [ ] T010 [US2] Add `chargeCents` to `Nanodollars` (integer ceil of x 125 / 1e9).
- [ ] T011 [US6] Extend `NanodollarsTest`: `formatCents` (0, 47, 1234, 5) and `formatNano` (373875000 -> `0.373875000`, 5, 0, 1e9, a value above 10 USD).
- [ ] T012 [US6] Add `formatCents`, `formatNano` (integer division and `str_pad`, no float).

## Phase 3: Pricing table and estimator (US3)

- [ ] T013 [US3] Create fixture `tests/Fixtures/pricing.json` (the live payload from research.md) and test `tests/Unit/Pricing/PricingTableTest.php`: parses; variance 0.15 -> 1500 bp; missing size, quality, or a non-string rate throws `InvalidPricing`.
- [ ] T014 [US3] Create `app/Pricing/PricingTable.php` and exceptions `app/Pricing/InvalidPricing.php`, `app/Pricing/PricingUnavailable.php`.
- [ ] T015 [US3] Test `tests/Unit/Pricing/EstimatorTest.php` with a table built from the fixture: worked example (min 286,225,000 / 36 cents, max 373,875,000 / 47 cents); 0 refs; low quality reasoning min 0; Unicode prompts (8 emoji, 8 accented letters = 2 text tokens, not byte-based); 1 char; 4,000 chars; round-down min / round-up max for a length where `t x 0.15` is fractional (e.g. 10 chars -> t=3: min 2, max 4); each size and quality output token mapping.
- [ ] T016 [US3] Create `app/Pricing/Estimate.php` and `app/Pricing/Estimator.php` (takes `PricingSource`; tests bind a stub source via the container).

## Phase 4: Pricing source and cache (US5)

- [ ] T017 [US5] Test `tests/Feature/Money/PricingSourceTest.php`: `Http::fake` returns fixture; two `get()` within 10 minutes = 1 request; after `travel(11)->minutes` = 2; no Authorization header sent; 500 or malformed payload throws `PricingUnavailable` and caches nothing; frozen-rates cost unchanged when the cached table changes.
- [ ] T018 [US5] Create `app/Pricing/PricingSource.php`.

## Phase 5: Validation and endpoint (US4)

- [ ] T019 [US4] Test `tests/Feature/Money/EstimateEndpointTest.php`: 200 JSON for the worked example; guest rejected (401 on JSON); each invalid field returns 422 (bad size, bad quality, 5 reference images, 4,001 chars, empty prompt, extra-long accepted at 4,000); 503 when pricing is down; 429 after the limit is exceeded.
- [ ] T020 [US4] Create `app/Concerns/GenerationInputRules.php`, `app/Http/Requests/EstimateRequest.php`, `app/Http/Controllers/EstimateController.php`; add `POST /estimate` in `routes/web.php` with `auth` and `throttle:estimate`; define the `estimate` limiter (30 per minute per user) in `AppServiceProvider`.

## Phase 6: Polish

- [ ] T021 Self-check for floats: `grep -nE "float|\(int\)|round\(|ceil\(|floor\(|/ ?[0-9]*\.[0-9]" app/Money app/Pricing` returns only the single documented variance conversion in `PricingTable`.
- [ ] T022 Run `composer quality-gate` (Pest, Pint, Larastan, vue-tsc, audits) green; fix findings; refactor duplication if any.
- [ ] T023 Commit as `feat(money): ...` per phase or one commit; no push.

## Dependencies

T003-T004, T005-T006 (needs T004), T007-T008 (needs T006), T009-T012 (need T004), T013-T014 (needs T006), T015-T016 (needs T008, T010, T014, T002), T017-T018 (needs T014), T019-T020 (needs T016, T018, T002). T001/T002 are independent of everything.

## Coverage

US1: T003-T008. US2: T009-T010. US3: T013-T016. US4: T019-T020. US5: T017-T018. US6: T011-T012. FR-001 via T021.
