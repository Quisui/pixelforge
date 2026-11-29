# Implementation Plan: Balances and Security

**Branch**: `006-balances-security` | **Date**: 2026-11-29 | **Spec**: [spec.md](spec.md)

## Summary

One table, one ledger class, one listener, one purchase endpoint, one credits page endpoint; plus one middleware, one policy gate, a limiter, a one-line session revocation, and `SECURITY.md`. The ledger is the only code that writes or reads balances. The applier stays ignorant of money-in-the-ledger: it only reports "became final" and fires `GenerationFinalized`; `SettleCredits` does the rest. No packages, no interfaces, no stored balance.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44; uses 003 (`Generation`, `CreateGeneration`, `GenerationStateApplier`, policy) and 002 (`Charge::formatCents`, `Estimator`).
**Storage**: PostgreSQL 17; new `credit_entries`.
**Testing**: Pest on Postgres, `DB_DATABASE=pixelforge_test_006` (phpunit.xml not changed). Concurrency tests use a second connection.
**Constraints**: integer cents, append-only, exactly-once by index.
**Scale/Scope**: about 20 small files, about 80 tests.

## Constitution Check

| Principle | Status |
|---|---|
| I Money correctness | Whole cents only; signed integer ledger; unique indexes make one hold, one release, one charge per generation a database fact; charge amount is 003's `charged_cents` (never recomputed); failed = release only. |
| II Idempotency | Purchase token unique per user; settlement via `insertOrIgnore`; hold inside the submit transaction under the user lock. |
| III Resilience | Lost listener repaired by `credits:settle-missing`; give-up path (003) releases the hold through the same listener. |
| IV Test-first | Every task is test then code; concurrency tested with two connections. |
| V Simplicity | No balance column, no payment package, no interface for the ledger (one implementation), no event sourcing framework; `CreditPack` enum replaces if-chains. |
| VI Security | Policies, gate, throttles, headers, cookies, session revocation, SECURITY.md. |
| VII UX clarity | The insufficient-credit message states needed vs available and links to Credits. |
| VIII Theme | N/A (no UI here). |

No violations. Re-checked after design: unchanged.

## Design

| File | Responsibility |
|---|---|
| `database/migrations/..._create_credit_entries_table.php` | table, FKs, CHECKs, partial unique indexes (raw `DB::statement`), backfill `signup` top-up for existing users. |
| `app/Enums/CreditKind.php` | `Topup, Hold, Release, Charge`; no behaviour beyond the cases (sign rule lives in the DB). |
| `app/Enums/CreditPack.php` | `cents()`, `label()`. |
| `app/Models/CreditEntry.php` | `UPDATED_AT = null`; `updating`/`deleting` throw `LogicException`; casts; `belongsTo` user and generation. |
| `app/Credits/CreditLedger.php` | the only writer/reader: `available`, `held`, `topup`, `hold`, `settle`. |
| `app/Credits/InsufficientCredits.php` | exception with `needed`, `available`; `render()` produces the 422 JSON or redirect with the `credits` error. |
| `app/Listeners/SettleCredits.php` | `ShouldQueue`, `afterCommit`, `tries 5`, calls `CreditLedger::settle`. |
| `app/Events/GenerationFinalized.php` | `Generation` property (added here per S7). |
| `app/Generations/GenerationStateApplier.php` | `transition()` returns bool "became final"; event dispatched after commit only on true. |
| `app/Generations/CreateGeneration.php` | after lock and in-flight check: estimate, `available`, throw, insert, `CreditLedger::hold`. |
| `app/Actions/Fortify/CreateNewUser.php` | calls `CreditLedger::topup($user, 100, 'signup')` in a transaction with creation. |
| `app/Console/Commands/SettleMissingCredits.php` | `credits:settle-missing`; same query reusable by 004 (a static method on the ledger, `unsettledGenerations()`). |
| `app/Http/Controllers/CreditController.php` | `index` (page props), `purchase` (validates, calls ledger). Thin. |
| `app/Http/Requests/PurchaseCreditsRequest.php` | `pack` enum, `token` uuid. |
| `app/Http/Middleware/SecurityHeaders.php` | all headers; CSP builder is a private method (one place). |
| `app/Providers/AppServiceProvider.php` | `purchase` limiter, `Gate::define('admin', ...)`. |
| `app/Http/Controllers/Settings/SecurityController.php` | `update` calls `revokeSessions(except: session id)`. |
| `resources/views/app.blade.php` | nonce on inline script and style. |
| `bootstrap/app.php` | append `SecurityHeaders` to `web`. |
| `SECURITY.md`, `README.md` | policy and link. |
| `routes/web.php` | `GET credits`, `POST credits/purchase`. |
| `tests/...` | see tasks. |

### Submit with hold (inside the 003 transaction)

```
DB::transaction:
  user = User::lockForUpdate()
  reject if in-flight >= 2                      (003)
  est = Estimator::estimate(PricingSource::get(), ...)   (503 on PricingUnavailable)
  avail = ledger.available(user)                  (same transaction, lock held)
  if avail < est.max_cents: throw InsufficientCredits
  g = Generation::create(... estimate columns ...)
  ledger.hold(user, g)                            (-g.estimate_max_cents, key none)
after commit: SubmitGeneration::dispatch(g)
```

Because both the in-flight check and the balance check run under the same user lock, concurrent submits are serialized and cannot both pass.

### Settlement

```
GenerationFinalized(g) -> SettleCredits::handle
  ledger.settle(g):
    hold = entry(g, hold)   // may be null for pre-006 rows
    if hold: insertOrIgnore release  (+(-hold.cents))
    if g.status == succeeded: insertOrIgnore charge (-g.charged_cents)
    if available < 0: Log::warning('credit overrun', user id, generation id)   // no secrets
```

`settle` is a pure function of the generation row and existing entries, so the listener, the command and 004 catch-up all call the same method.

### Purchase

`POST /credits/purchase {pack, token}` -> `CreditLedger::topup($user, CreditPack::from($pack)->cents(), $token)` returns bool "added"; both outcomes answer success; JSON 201 vs 200.

### Headers and CSP

`SecurityHeaders::handle` sets headers on every response (also error pages and Inertia XHR). `Vite::useCspNonce()` is called at the top of the middleware so the nonce exists before the view renders. Policy:

```
default-src 'self'; script-src 'self' 'nonce-{n}'; style-src 'self' 'unsafe-inline';
img-src 'self' data: {bucket host}; font-src 'self' data:; connect-src 'self';
object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'
```

With `public/hot`: append the Vite origin (`http://localhost:5173`, `ws://localhost:5173`, and the herd host if different) to script, style, connect and font sources. Manual check recorded: load `/`, login, dashboard, settings under `npm run dev` and under a built bundle, console shows no CSP violation.

### Password change

`SecurityController::update`: after `update`, `$user->revokeSessions(except: $request->session()->getId())`. Second factors untouched (spec Open question 2).

### Second factors

See research. Decision recorded in SECURITY.md: TOTP and passkeys optional; no forced factor for admins because the reviewer is an admin with password sign-in; residual risk accepted.

### SECURITY.md content

Sections: Reporting, Scope, Control mapping (table: Annex A id and title | Pixelforge control | where in code | test), Second-factor guidance, Known limits and accepted risks, Not claimed. Known limits include: email change revokes second factors (password required to change email) - accepted trade-off from hardening; password required to change email; password reset revokes sessions only; reviewer is an admin without enforced second factor; `style-src 'unsafe-inline'`; fake payments; credit overrun can go negative; no WAF or SIEM; no penetration test; `composer audit` and `npm audit` run in the gate but depend on advisory databases; single-region Laravel Cloud, no formal backup test; sessions in the database.

## Contracts

`POST /credits/purchase` `{pack: 5|10|25, token: uuid}`: 201 `{"available_cents":N,"added":true}`; 200 same with `added:false` on repeat; 422; 429; 401.
`GET /credits` (Inertia `credits/Index`): `{balance_cents, held_cents, packs:[{value,cents,label}], purchase_token, entries: paginator of {id,kind,cents,generation_id,created_at}}`.
`POST /generations` extra failure: 422 `{"code":"insufficient_credits","message":"...","credits_url":"/credits","errors":{"credits":["..."]}}`.

## Project Structure

```text
specs/006-balances-security/{spec,plan,research,data-model,tasks,analyze}.md, checklists/requirements.md
app/Enums/{CreditKind,CreditPack}.php
app/Models/CreditEntry.php (+ User::creditEntries, Generation::creditEntries)
app/Credits/{CreditLedger,InsufficientCredits}.php
app/Listeners/SettleCredits.php, app/Events/GenerationFinalized.php
app/Http/{Controllers/CreditController,Requests/PurchaseCreditsRequest,Middleware/SecurityHeaders}.php
app/Console/Commands/SettleMissingCredits.php
database/migrations/*_create_credit_entries_table.php, database/factories/CreditEntryFactory.php
SECURITY.md
tests/Unit/Enums/CreditPackTest.php, tests/Feature/Credits/*, tests/Feature/Security/*
```

## Complexity Tracking

None. Rejected on purpose: a balance column or cache (drift), a `LedgerInterface` (one implementation), a payment package, `spatie/laravel-csp` or `bepsvpt/secure-headers` (a 60-line middleware is enough and no new package without approval), forcing 2FA on admins, a purchase table separate from the ledger (the ledger row plus its `request_key` is the purchase record), a scheduler (Laravel Cloud hibernation).
