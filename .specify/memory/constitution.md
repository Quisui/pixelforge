# Pixelforge Constitution

## Core Principles

### I. Money Correctness (NON-NEGOTIABLE)
- Provider cost is stored as integer nanodollars (1 USD = 1,000,000,000) and MUST match the Pixelforge `/v1/usage` figures exactly.
- User charge = ceil(provider cost x 1.25) rounded up to a whole cent. Money MUST NOT use floats anywhere (PHP, SQL, JS); use integers or exact decimal strings.
- A failed generation costs the user $0. A charge is recorded exactly once per generation, enforced by a database constraint, not only by code.
- Estimates are ranges (min and max); the maximum is held at submit and released or settled when the final state is known.

Rationale: correct money is the first grading criterion and the only unrecoverable class of bug.

### II. Idempotency and Forward-Only State
- Generation status moves only queued -> processing -> succeeded|failed. Final states never change; stale or out-of-order events are ignored.
- Every webhook event is stored by its event id and processed once; duplicates are acknowledged and not re-applied.
- Every money-moving or provider-calling action carries an idempotency key; retries and double clicks MUST NOT double-charge or double-submit.

### III. External API Resilience
- Honour `Retry-After` on 429 and 503; branch on `error.code`, never on message text.
- A submit with an unknown outcome (timeout, network error) MUST NOT be treated as free or failed until resolved by idempotent replay or lookup; it shows as "Confirming...".
- Unresolved submits give up after 1 hour: failed, $0, hold released.
- Webhook delivery is not guaranteed; polling catches up. Webhooks are verified (HMAC-SHA256, 300 s tolerance, constant-time compare) before any processing.

### IV. Test-First (NON-NEGOTIABLE)
- Tests are written before implementation (Pest, real Postgres test database, never SQLite).
- Quality gate for every change: Pest, Pint, Larastan level 6 or higher (currently 7), vue-tsc, all green.
- Money, webhook, and state-machine logic needs tests for duplicates, out-of-order events, and rounding edge cases.

### V. Simplicity
- No new package without the owner's approval. No speculative abstractions, interfaces with one implementation, or config for constant values.
- Prefer framework features and database constraints over custom code.

### VI. Security
- Authorize every resource (owner or admin); secrets (API key, webhook secret) live only in environment variables and MUST NOT be logged or sent to the browser.
- Throttle own endpoints; set security headers and secure cookies; keep audit records for admin and money actions.
- `SECURITY.md` maps controls to ISO 27001 Annex A, worded "aligned with", never "compliant".

### VII. UX Clarity
- Status labels are exactly `queued`, `processing`, `succeeded`, `failed`.
- Costs are shown as plain text, estimate before submit and actual after; errors state what happened and what to do.
- Accessibility: live updates use `aria-live`, full keyboard use, `prefers-reduced-motion` respected, light and dark themes.

### VIII. Original Theme (IP Rule)
- The UI uses an original 1970s retro-futurist theme. No names, logos, or characters from Loki, the TVA, or Miss Minutes.

## Development Workflow

- One spec-kit spec per branch, named `NNN-name`; Claude orchestrates, Codex implements, shipgate audits.
- Conventional commits. Merge to `main` with `--no-ff`. Agents never push; the owner pushes.
- No `.env` reads in tooling output; no production keys in development.
- CI runs the same gate as the local `composer quality-gate`.

## Governance

This constitution supersedes other practices. Amendments are made through a spec-kit constitution update with a version bump (MAJOR: principle removed or redefined; MINOR: principle added or expanded; PATCH: wording). Every spec, plan, and review MUST check compliance; any deviation is justified in the plan.

**Version**: 1.0.0 | **Ratified**: 2026-11-28 | **Last Amended**: 2026-11-28
