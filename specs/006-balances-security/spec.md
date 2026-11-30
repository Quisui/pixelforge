# Feature Specification: Balances and Security

**Feature Branch**: `006-balances-security`

**Created**: 2026-11-29

**Status**: Draft

**Input**: User description: "Credits: an append-only ledger in whole cents, signup and reviewer top-ups, idempotent fake Buy credits packs, a hold at submit, settle through the GenerationFinalized listener, a Credits page backend. Security: policies, admin gate, no secrets in logs, throttles, security headers, secure cookies, session revocation on password change, second-factor recommendation, SECURITY.md with ISO 27001 Annex A mapping."

## Glossary

(Terms from 001 to 003 apply: Generation, Estimate, Hold, Charge, Settle, In flight, Snapshot, Applier.)

- **Ledger**: the `credit_entries` table. Append-only; a balance is never stored, only summed.
- **Entry**: one signed row in whole cents. Kinds: `topup` (+), `hold` (-), `release` (+), `charge` (-).
- **Available**: `SUM(cents)` of a user's entries. Holds are already subtracted, so available is what the user can still spend.
- **Pack**: a fixed top-up the user can "buy": $5, $10 or $25 (`CreditPack` enum). Fake: no payment provider, no card data.
- **Purchase token**: a client-generated uuid sent with a purchase; the same token never adds credit twice.
- **Became final**: `GenerationStateApplier::transition()` returns `true` only for the call that moved a row to `succeeded` or `failed` (003, skeptic S7). That call fires `GenerationFinalized`.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Money is a ledger, and every user starts with credit (Priority: P1)

**Why this priority**: the balance rule and the exactly-once charge are constitution I; everything else here builds on the table.

**Independent Test**: Pest tests on Postgres insert entries directly and assert the constraints.

**Acceptance Scenarios**:

1. **Given** a new registration, **Then** the user has one `topup` of 100 cents (key `signup`) and available = 100.
2. **Given** the reviewer account (007 creates it through the same `CreditLedger`), **Then** it receives one `topup` of 1,000 cents (key `reviewer`).
3. **Given** a generation, **When** a second `hold`, second `release` or second `charge` entry is inserted for it, **Then** the database refuses it (partial unique index on `(generation_id, kind)`).
4. **Given** an entry with the wrong sign for its kind (negative top-up, positive hold or charge, negative release), **Then** the database refuses it.
5. **Given** any entry, **When** it is updated or deleted through Eloquent, **Then** an exception is thrown (append-only); a user row with entries cannot be hard deleted (foreign key without cascade); `User::anonymize()` leaves entries untouched.
6. **Given** users that existed before this migration, **Then** each receives the `signup` top-up once (the migration is idempotent through the same unique key).

---

### User Story 2 - Submit places a hold, and blocks when it cannot be afforded (Priority: P1)

**Why this priority**: it is the "max estimate held at submit" rule from the brief and constitution I.

**Independent Test**: feature tests on `POST /generations` with `Queue::fake` and `Http::fake` for pricing.

**Acceptance Scenarios**:

1. **Given** available 100 and an estimate max of 47 cents, **When** the user submits, **Then** in the same transaction as the generation insert one `hold` of -47 exists for it, and available is 53.
2. **Given** the hold amount, **Then** it equals the `estimate_max_cents` of the row created in that same transaction, computed from the pricing table fetched in that transaction, never a number sent by the client or shown earlier by `/estimate`.
3. **Given** available 30 and a max estimate of 47, **When** the user submits, **Then** the response is 422 with `code: insufficient_credits`, a plain message naming the needed amount and the available amount (for example "This generation needs up to $0.47 held, you have $0.30. Buy credits to continue."), a `credits_url` pointing at the Credits page, and no generation, no hold and no job exist.
4. **Given** available exactly equal to the max estimate, **Then** the submit is accepted (available becomes 0).
5. **Given** two simultaneous submits that together exceed the balance, **Then** exactly one succeeds (the user-row lock from 003 serializes the check and the hold; a real two-connection test proves it).
6. **Given** the generation row insert or the hold insert fails, **Then** neither exists (one transaction).
7. **Given** a negative available balance (an overrun, see Edge Cases), **Then** submits are blocked the same way.

---

### User Story 3 - Settlement through the GenerationFinalized listener (Priority: P1)

**Why this priority**: it turns the hold into a charge exactly once; it is the money-correctness core of this spec.

**Independent Test**: Pest tests fire the applier with snapshots, and call the listener directly.

**Acceptance Scenarios**:

1. **Given** a generation with a hold of 47 that becomes `succeeded` with `charged_cents` 47, **Then** exactly one `release` of +47 and one `charge` of -47 are appended; available is back to what it was before the submit minus 47.
2. **Given** a generation that becomes `failed`, **Then** exactly one `release` of the hold amount is appended and no `charge`; the user's net cost is 0.
3. **Given** the listener runs twice for one generation (queue retry, duplicate event, reconcile command), **Then** no second entry exists and no error surfaces (unique index plus `insertOrIgnore`).
4. **Given** `GenerationFinalized` is dispatched, **Then** it is dispatched only when `transition()` returned `true`; applying a duplicate or stale snapshot dispatches nothing (003 behaviour, now with a real listener).
5. **Given** actual charge above the hold (provider rates changed between estimate and creation), **Then** the charge is still the exact `charged_cents`, available may become negative, and an admin log line is written.
6. **Given** a final generation without a hold entry (created before 006), **Then** the listener appends only the `charge` for a success and nothing for a failure.
7. **Given** the listener was lost (crash after commit), **When** `php artisan credits:settle-missing` runs, **Then** every final generation without its release (and charge when succeeded) is settled; running it again changes nothing.

---

### User Story 4 - Buy credits, safely, twice-click safe (Priority: P1)

**Why this priority**: it is a graded "idempotent action" and the only way for a user to continue after the first dollar.

**Independent Test**: feature tests posting the same token repeatedly and concurrently.

**Acceptance Scenarios**:

1. **Given** pack `10` and token T, **When** the user POSTs `/credits/purchase`, **Then** one `topup` of 1,000 cents with `request_key` T exists and the response is a redirect back with a success flash (JSON: 201 with the new available).
2. **Given** the same token T posted again (double click, retry, two tabs), **Then** no second entry is added and the response is the same success (200 JSON, redirect for Inertia).
3. **Given** two simultaneous posts with token T, **Then** exactly one entry exists (unique index on `(user_id, request_key)`).
4. **Given** token T already used by another user, **Then** it is independent (the index is per user).
5. **Given** a pack other than 5, 10, 25 or a missing or non-uuid token, **Then** 422 and nothing is added. Amounts come only from `CreditPack`, never from the request.
6. **Given** a guest or an unverified user, **Then** refused. Given more than 6 purchases a minute, **Then** 429.

---

### User Story 5 - Credits page backend (Priority: P2)

**Acceptance Scenarios**:

1. **Given** a user, **When** they GET `/credits`, **Then** Inertia component `credits/Index` receives `balance_cents`, `held_cents` (sum of holds whose generation is not yet released), `packs` (value, cents, label), a fresh `purchase_token` uuid, and `entries` (20 per page, newest first: id, kind, cents, generation_id or null, created_at).
2. **Given** another user's entries, **Then** they never appear; a guest is redirected to login.
3. **Given** many entries, **Then** the page is paginated (no unbounded query).

---

### User Story 6 - Access control and the admin gate (Priority: P1)

**Acceptance Scenarios**:

1. **Given** a generation, **Then** `GenerationPolicy` allows `view` to its owner and to admins, and nothing else; the policy is the only place that decides (controllers call `authorize`, never compare ids).
2. **Given** a non-admin on a route behind the `admin` gate, **Then** 403; an admin gets through. `is_admin` is never mass assignable and never accepted from a request.
3. **Given** ledger entries, **Then** a user can only read their own (queries are scoped through `$request->user()->creditEntries()`; there is no route taking an entry or user id).
4. **Given** a table of every route, **Then** a test asserts each non-public route carries `auth` and each money or generation route carries `verified` (a regression net that fails when a route is added without middleware).
_Superseded by rulings B3/B6 (ADR 0001)._

---

### User Story 7 - Throttles, headers and cookies (Priority: P1)

**Acceptance Scenarios**:

1. **Given** the limiters, **Then** `estimate` 30/min (exists), `generate` 10/min (003), and new `purchase` 6/min, all per user.
2. **Given** any web response, **Then** it carries `Content-Security-Policy`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, microphone, geolocation, payment off; `publickey-credentials-*` self for passkeys); and `Strict-Transport-Security` (max-age 1 year, includeSubDomains) only in production over HTTPS.
_Superseded by rulings B3/B6 (ADR 0001)._
3. **Given** the CSP, **Then** scripts and styles from the app's own build and the inline theme snippet work through a per-request nonce (`Vite::useCspNonce()`); the Vite dev server origins are added only when the `public/hot` file exists; `frame-ancestors 'none'`, `base-uri 'self'`, `form-action 'self'`, `object-src 'none'`; images allow `self`, `data:` and the image bucket host (005).
4. **Given** production configuration, **Then** session cookies are `Secure`, `HttpOnly`, `SameSite=Lax`, and the session is encrypted (config defaults set in code or `.env.example`, asserted by a config test with the production environment).
5. **Given** an exception, a log line or a Pixelforge call, **Then** the API key and webhook secret never appear (a test fakes a failing client with a known key and asserts the log, exception message and Inertia props do not contain it; shared props are asserted against an allow-list).

---

### User Story 8 - Password change revokes other sessions (Priority: P1)

**Acceptance Scenarios**:

1. **Given** a user logged in on two browsers, **When** they change their password in one, **Then** the other session is deleted and its remember token invalidated; the current session survives.
2. **Given** a wrong current password, **Then** nothing changes and no session is revoked.
3. **Given** the user has 2FA or passkeys, **Then** they are kept (revoking them on a self-service change would silently weaken the owner's own protection; see Open questions and SECURITY.md).
_Superseded by rulings B3/B6 (ADR 0001)._

---

### User Story 9 - SECURITY.md (Priority: P1)

**Acceptance Scenarios**:

1. **Given** the repository root, **Then** `SECURITY.md` exists with: how to report, scope, a control table mapping each implemented control to an ISO/IEC 27001:2022 Annex A control (wording "aligned with", never "compliant" or "certified"), the second-factor recommendation, and a "Known limits and accepted risks" list that includes the four hardening items below.
2. **Given** a test, **Then** `SECURITY.md` is checked for the words "compliant" and "certified" used as claims (fails the build if present outside a negation) and for every control row naming a code path that exists.

### Edge Cases

- **Overrun**: the held maximum should bound the real charge; if Pixelforge's frozen rates are higher than the table used for the estimate, the actual charge can exceed the hold. The charge is exact; the balance may go below zero; submits stay blocked until the user buys credit.
- **Stuck holds**: a generation stuck in flight keeps its hold. The 1-hour give-up (003) fails it and releases the hold through the same listener.
- **Zero-cost success**: a charge entry of 0 cents is allowed (sign check is `<= 0` for charge and hold).
- **Retry** (003) creates a new generation and a new hold; the old generation's entries are untouched.
- **Anonymized users** keep their entries; the balance of an anonymized account is not spendable (login impossible).
- **Currency display**: cents formatted with the 002 `Charge::formatCents`; no floats anywhere in PHP, SQL or JS.
- **Clock and ordering**: entries are ordered by `id`, not by `created_at`.
- **CSP and hot reload**: with the Vite dev server running, pages must still load (hot origins allowed locally only).

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: A `credit_entries` table MUST hold `id`, `user_id` (FK, `restrictOnDelete`), `kind` (CHECK in topup, hold, release, charge), `cents` (integer, signed), nullable `generation_id` (uuid FK, `restrictOnDelete`), nullable `request_key` (varchar 64), `created_at`. No `updated_at`.
- **FR-002**: The database MUST enforce: sign per kind (`topup > 0`, `hold <= 0`, `release >= 0`, `charge <= 0`); `generation_id` set if and only if kind is hold, release or charge; partial unique index `(generation_id, kind) WHERE generation_id IS NOT NULL`; partial unique index `(user_id, request_key) WHERE request_key IS NOT NULL`; index `(user_id, id)`.
- **FR-003**: `CreditEntry` MUST be append-only: `updating` and `deleting` throw; `$timestamps` only `created_at`; fillable closed to the code paths in `CreditLedger`.
- **FR-004**: `CreditLedger` (one class, one responsibility) MUST expose `available(User): int`, `topup(User, int $cents, string $key): bool`, `hold(User, Generation): void`, `settle(Generation): void`. Every append uses `insertOrIgnore` against the unique indexes so repeats are no-ops.
- **FR-005**: `CreditPack` MUST be a backed enum (`5`, `10`, `25`) with `cents()` and `label()`; amounts come from it only.
- **FR-006**: New users MUST receive a 100-cent `signup` top-up in the same transaction as registration; the reviewer receives 1,000 cents with key `reviewer` (the command itself is 007).
- **FR-007**: `CreateGeneration` MUST, inside its existing transaction and after the user-row lock and in-flight check: compute the estimate, read `available`, throw `InsufficientCredits` when `available < estimate_max_cents`, insert the generation, then `CreditLedger::hold`. The "// 006: reserve hold here" comment from 003 is replaced by this call.
- **FR-008**: `InsufficientCredits` MUST render as 422 with `code`, `message`, `credits_url`; Inertia requests get a redirect back with the same error bag key `credits`.
- **FR-009**: `GenerationStateApplier::transition()` MUST return a bool "became final" (003 skeptic S7), and the applier MUST dispatch `GenerationFinalized` after commit only when it is true. This spec adds the event class with a `Generation` property and its first listener; 005 adds a second listener (image copy) later.
- **FR-010**: `SettleCredits` listener MUST be queued (after commit, 5 tries, backoff) and call `CreditLedger::settle`, which appends `release` of the hold amount, and `charge` of `-charged_cents` when `succeeded`. It MUST be safe to run any number of times.
- **FR-011**: `credits:settle-missing` Artisan command MUST find final generations lacking their release or (when succeeded) charge and call `settle` for each; the 004 catch-up job calls the same code.
- **FR-012**: `POST /credits/purchase` (`auth`, `verified`, `throttle:purchase`) MUST validate `pack` (enum) and `token` (uuid), insert one `topup` with `request_key` = token via `CreditLedger::topup`, and return the same successful response for repeats.
_Superseded by rulings B3/B6 (ADR 0001)._
- **FR-013**: `GET /credits` MUST return the props in User Story 5.
- **FR-014**: `GenerationPolicy::view` (003) is the single owner-or-admin rule; add `admin` gate (`$user->is_admin`) used by `can:admin` route middleware; 008 uses it.
- **FR-015**: `SecurityHeaders` middleware MUST be appended to the `web` group and set the headers in User Story 7; HSTS only when `app()->isProduction()` and the request is secure.
- **FR-016**: `resources/views/app.blade.php` inline script and style MUST carry the CSP nonce.
- **FR-017**: `RateLimiter::for('purchase', ...)` 6 per minute per user in `AppServiceProvider`.
- **FR-018**: `SecurityController::update` MUST call `revokeSessions(except: current session id)` after a successful password change.
- **FR-019**: Log hygiene: no `Log::` call, exception message or Inertia shared prop contains `config('services.pixelforge.key')` or the webhook secret; verified by tests and a grep task.
- **FR-020**: `SECURITY.md` MUST be created as in User Story 9, and README links to it.
- **FR-021**: No payment provider, no real card handling, no new package, no stored balance column, no admin refund UI (008), no Credits page Vue component (005 owns UI; this spec fixes its props).

### Key Entities

- **CreditEntry**: one immutable signed amount in cents with a kind, optionally tied to a generation or a purchase token.
- **CreditPack**: enum of the three purchasable amounts.
- **CreditLedger**: the only writer and reader of balances.
- **SettleCredits**: listener of `GenerationFinalized`.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: The worked example (hold 47, success at 47) leaves available = start - 47 after settlement; the failure case leaves available = start; both in automated tests.
- **SC-002**: Settlement run N times (1 to 5, including interleaved reconcile) leaves exactly one release and at most one charge per generation (counted in SQL).
- **SC-003**: 20 repeated and concurrent purchases with one token add exactly one entry.
- **SC-004**: Two concurrent submits with balance for only one create exactly one generation and one hold.
- **SC-005**: Every response of a sample of routes includes the required security headers; the CSP does not break the page under the Vite dev server (manual check recorded in the plan).
- **SC-006**: Password change deletes all other sessions of the user and none of another user's.
- **SC-007**: `composer quality-gate` passes on `pixelforge_test_006`.

## Assumptions

- 003 is merged first, including skeptic answers S1 to S9; `transition()` is changed to return a bool in this spec if 003 still returns void.
- Email verification is on (001 hardening); unverified users cannot buy credits or submit.
- `estimate_max_cents` exists on `generations` (003 data model) and is computed in `CreateGeneration` from `PricingSource` + `Estimator`.
- The queue is the database queue in production; tests run listeners synchronously where they test settlement and fake the queue where they do not.
- Credit is fake money: purchases are free by design for the assessment; this is stated on the page and in SECURITY.md.

## Out of Scope

- A real payment provider, refunds, invoices, tax, negative-balance collection.
- The Credits and History Vue pages and their styling (005); this spec fixes their props only.
- Webhook route, signature check, polling (004); reviewer command and deploy config (007); admin report (008).
- WAF, IP allow-listing, SIEM, penetration test, formal ISO certification.

## Open questions

1. **Second factors**: recommendation in plan section "Second factors" is to add nothing new, keep TOTP and passkeys optional, and not force them on the reviewer admin account. Confirm.
2. **Password change and second factors**: revoke only other sessions (default here), or also passkeys and 2FA like the 001 reset decision considered? Default keeps them because the change already requires the current password and wiping them would lower the owner's own protection.
3. **Overrun handling**: allow a negative balance (default) or cap the charge at the hold? Capping would under-charge and break "charge = ceil(cost x 1.25)".
4. **Settlement safety net**: `credits:settle-missing` is run by the 004 catch-up job only (no cron on Laravel Cloud hibernation). Confirm no scheduler.
5. **CSP rollout**: ship enforcing (default) or report-only first? Report-only needs a report endpoint, which this spec does not add.
6. **Signup credit backfill**: existing local and prod users get the $1 top-up in the migration (default). Confirm for prod (there is none yet).
