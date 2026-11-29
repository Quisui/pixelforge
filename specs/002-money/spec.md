# Feature Specification: Money Core

**Feature Branch**: `002-money`

**Created**: 2026-11-29

**Status**: Draft

**Input**: User description: "The money core: exact integer nanodollar arithmetic, Pixelforge rate parsing, provider cost, user charge (provider cost plus 25%, rounded up to whole cents), pre-submit estimate range from the cached public pricing, Size and Quality enums with input validation, a JSON estimate endpoint, display helpers, and exact Pest tests. No generation submit and no generation tables."

## Glossary

(Terms from 001-foundation apply: Generation, Estimate, Hold, Charge, Provider cost.)

- **Nanodollar**: 1/1,000,000,000 USD, the unit of provider cost. Stored and computed as an integer.
- **Rates**: the four per-1M-token prices (input text, input image, output, reasoning) as Pixelforge publishes them, e.g. `"5.00"`.
- **Frozen rates**: the `rates` object stored on a generation at creation. Actual cost always uses these, never the current pricing.
- **Pricing table**: the public `GET /v1/pricing` payload (rates plus token tables), cached 10 minutes, used only for estimates.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Provider cost matches Pixelforge exactly (Priority: P1)

Given a generation's token usage and its frozen rates, the app computes the provider cost in whole nanodollars, identical to the `cost_usd` Pixelforge reports in `/v1/usage`.

**Why this priority**: constitution principle I; money correctness is the first grading criterion.

**Independent Test**: unit tests with exact token counts and rates; compare against hand-computed 9-decimal strings.

**Acceptance Scenarios**:

1. **Given** rates 5.00 / 10.00 / 40.00 / 12.50 and usage 115 text, 1,530 image, 6,450 output, 8,000 reasoning tokens, **When** cost is computed, **Then** it is 373,875,000 nanodollars and displays as `0.373875000`.
2. **Given** zero tokens of every type, **When** cost is computed, **Then** it is 0.
3. **Given** a rate string with more than 3 decimals (e.g. `"5.0001"`) or malformed text (`"abc"`, `""`, `"-1"`, `"1e2"`), **When** rates are parsed, **Then** parsing fails with a clear error and no cost is produced.

---

### User Story 2 - User charge is provider cost plus 25%, rounded up to a cent (Priority: P1)

The user pays `ceil(provider cost x 1.25)` to whole cents. A failed generation costs $0.

**Why this priority**: the owner's pricing decision and the second money rule.

**Independent Test**: unit tests for exact boundaries (one nanodollar over a cent boundary rounds up).

**Acceptance Scenarios**:

1. **Given** provider cost 373,875,000 nanodollars, **When** the charge is computed, **Then** it is 47 cents.
2. **Given** a provider cost whose x 1.25 value is exactly a whole number of cents (e.g. 8,000,000 nanodollars gives 10,000,000 = 1 cent), **Then** the charge is that exact cent amount (no extra cent).
3. **Given** a provider cost one nanodollar above that boundary (8,000,001), **Then** the charge is 2 cents.
4. **Given** provider cost 0 or a failed generation, **When** settled, **Then** the charge is 0.

---

### User Story 3 - Estimate range before submit (Priority: P1)

Before submitting, the user sees a minimum and maximum cost for their prompt, size, quality and reference images, in dollars and cents.

**Why this priority**: required by the assessment; the maximum is later held from credits (003/006).

**Independent Test**: unit tests with fixed pricing table; includes the documentation's worked example.

**Acceptance Scenarios**:

1. **Given** quality high, size 1536x1024, a 400-character prompt, 2 reference images, **When** estimated, **Then** the maximum provider cost is 373,875,000 nanodollars (`0.373875000`) and the maximum charge is 47 cents (`$0.47`); the minimum is 286,225,000 nanodollars and 36 cents (`$0.36`).
2. **Given** a prompt with multi-byte characters (e.g. 8 emoji or accented letters), **When** estimated, **Then** the length counted is Unicode code points (`mb_strlen`), not bytes.
3. **Given** a prompt of exactly 4,000 characters versus 4,001, **Then** 4,000 is accepted and 4,001 rejected.
4. **Given** the exact string that will be sent to Pixelforge, **When** it is estimated, **Then** the estimate counts that same string (no trimming or normalization inside the estimator).

---

### User Story 4 - Estimate endpoint for the form (Priority: P2)

The generate form asks the server for the estimate as the user edits, so there is one pricing implementation.

**Why this priority**: avoids duplicating pricing in JavaScript.

**Independent Test**: Pest feature tests with `Http::fake` for the pricing call.

**Acceptance Scenarios**:

1. **Given** a logged-in user and valid input, **When** they POST `/estimate`, **Then** they receive JSON with min and max in cents and in display strings.
2. **Given** a guest, **When** they POST `/estimate`, **Then** the request is refused as unauthenticated (401 for JSON requests).
3. **Given** invalid size, quality, more than 4 reference images, or a prompt over 4,000 characters, **When** posted, **Then** a 422 names the invalid field.
4. **Given** the pricing service is unreachable and nothing is cached, **When** posted, **Then** a clear 503 JSON error is returned (not a stack trace).
5. **Given** too many requests in a minute, **Then** a 429 is returned.

---

### User Story 5 - Pricing is cached, actual cost is not (Priority: P2)

**Why this priority**: estimates must be cheap and resilient; settlement must be reproducible.

**Independent Test**: `Http::fake` with call counting and a time travel past 10 minutes.

**Acceptance Scenarios**:

1. **Given** two estimates within 10 minutes, **Then** `/v1/pricing` is called once.
2. **Given** 10 minutes have passed, **Then** the next estimate refetches it.
3. **Given** cached pricing changes, **When** actual cost is computed with a generation's frozen rates, **Then** the result is unaffected.

---

### User Story 6 - Display helpers (Priority: P3)

**Acceptance Scenarios**:

1. **Given** 47 cents, **Then** it displays `$0.47`; 0 displays `$0.00`; 1,234 displays `$12.34`.
2. **Given** 373,875,000 nanodollars, **Then** it displays `0.373875000`; 5 displays `0.000000005`; 1,000,000,000 displays `1.000000000`.

### Edge Cases

- A rate that would give a fractional nanodollar per token (more than 3 decimals per 1M tokens) is rejected at parse time, never rounded.
- Text tokens: `ceil(characters / 4)`; the variance range rounds the minimum down and the maximum up to whole tokens; an empty prompt is rejected by validation (the API requires a prompt).
- Zero reference images adds zero image tokens; reasoning minimum can be 0 (low quality).
- Pricing payload missing a size, quality or rate, or with a non-string rate: treated as unavailable (503 for the endpoint), never partially used.
- Concurrent cache misses may each fetch once; the result is identical and harmless.
- Values near integer limits: provider cost per generation is at most about 1 USD, so 64-bit integers cannot overflow.
- The same pricing table must answer for both min and max so the range is consistent.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: All money MUST be integers (nanodollars for provider cost, cents for charge and credits). No float arithmetic on money anywhere.
- **FR-002**: Rate strings MUST be parsed from decimal text to an exact integer; strings with more than 3 decimal places, non-numeric text, negative values, or empty values MUST raise an error.
- **FR-003**: Provider cost MUST equal the sum over token types of tokens x rate / 1,000,000, in whole nanodollars, using the generation's frozen rates passed in by the caller.
- **FR-004**: User charge MUST equal `ceil(provider cost x 1.25)` rounded up to whole cents, computed with integers only; a failed generation MUST yield 0.
- **FR-005**: The estimate MUST compute text tokens as `ceil(mb_strlen(prompt) / 4)` using the current pricing table's characters per token, with min rounded down and max rounded up by `text_token_variance`.
- **FR-006**: The estimate MUST add `per_reference_image` (765) tokens per reference image, output tokens from the table by quality and size, and reasoning min and max by quality.
- **FR-007**: The estimate MUST return min and max provider cost (nanodollars) and min and max charge (cents).
- **FR-008**: The pricing table MUST be fetched from `GET /v1/pricing` (no auth) and cached for 10 minutes; actual cost MUST NOT read the cache.
- **FR-009**: `Size` (1024x1024, 1536x1024, 1024x1536) and `Quality` (low, medium, high) MUST be enums; input validation MUST accept only those values, at most 4 reference images, and a prompt of 1 to 4,000 characters.
- **FR-010**: `POST /estimate` MUST require authentication, be throttled, validate with the shared rules, and return the range from the same PHP pricing code. Pricing failure MUST return 503 JSON.
- **FR-011**: A formatter MUST render cents as `$0.47` and nanodollars as a 9-decimal string identical to the `/v1/usage` format.
- **FR-012**: No database tables, no generation submit, no credits ledger, and no new Composer or npm packages are added.

### Key Entities

- **Rates**: four exact per-token prices, built from the API's rate strings.
- **TokenUsage**: counts of text, image, output and reasoning tokens.
- **PricingTable**: rates plus the token tables from `/v1/pricing`.
- **Estimate**: min and max provider nanodollars and charge cents.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: The documentation's worked example (high, 1536x1024, 400 chars, 2 refs) yields provider max `0.373875000` and charge `$0.47` in an automated test.
- **SC-002**: 100% of money tests assert exact integers; zero use floating-point comparison.
- **SC-003**: Every rounding boundary (exact cent, one nanodollar over) is covered by a test.
- **SC-004**: Two estimates within 10 minutes cause exactly one pricing request.
- **SC-005**: `composer quality-gate` passes.

## Assumptions

- Pixelforge `/v1/usage` rounds nothing: its `cost_usd` equals the integer nanodollar cost printed with 9 decimals. Verified for the four rates published today; rate parsing guards future changes.
- The 25% markup is a fixed business rule (constant), not configuration.
- Estimate ranges ignore the 1-hour give-up, holds and balances; those belong to 003 and 006.
- Failed generations carry no provider cost for the user; whether Pixelforge bills them is irrelevant to the user charge (always 0).
- `text_token_variance` arrives as a JSON number (0.15); it is converted once to whole basis points (1,500) so token math stays integer.

## Out of Scope

- 003-generate: Pixelforge submit client, generations table, hold, the generate page itself (it will call `/estimate`).
- 004-webhooks, 005-history-ui, 006-balances-security (credits ledger, hold and settle), 007-deploy-reviewer, 008-admin-report.
- Currency other than USD; taxes; payments.

## Open questions

None blocking. Note for 003: the estimate endpoint accepts reference image URLs only to count them; URL reachability is validated at submit.
