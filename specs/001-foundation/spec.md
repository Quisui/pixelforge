# Feature Specification: Project Foundation

**Feature Branch**: `001-foundation`

**Created**: 2026-11-28

**Status**: Draft

**Input**: User description: "Project foundation: Laravel Vue starter kit configured for Pixelforge, with UTC and timestamptz, Postgres test database, email verification off, is_admin flag and user:make-admin command, account deletion that anonymizes, Pixelforge config from env, design tokens placeholder (light and dark), GitHub Actions CI, and a local quality-gate script."

## Glossary

- **Generation**: one image-generation request to Pixelforge, from submit to a final state (succeeded or failed).
- **Estimate**: the range (minimum and maximum) of what a generation may cost, shown before submit.
- **Hold**: the maximum estimate set aside from a user's credits at submit, until the generation is settled.
- **Charge**: what the user finally pays for a generation: provider cost plus 25%, rounded up to a whole cent. $0 when failed.
- **Provider cost**: what Pixelforge bills for a generation, exact, in nanodollars.
- **Reviewer**: the special admin account the assessors use to try the deployed app.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Developer runs one command and knows the project is healthy (Priority: P1)

A developer (or CI) runs a single quality gate and gets a pass or fail across tests, style, static analysis, type checks, and dependency audits.

**Why this priority**: every later spec is built and audited against this gate.

**Independent Test**: run the gate locally on a clean checkout; run the CI workflow on a pull request.

**Acceptance Scenarios**:

1. **Given** a clean checkout with dependencies installed, **When** the developer runs `composer quality-gate`, **Then** Pest, Pint (check mode), Larastan level 6 or higher (currently 7), vue-tsc, composer audit and npm audit all run and the command exits 0 only if all pass.
2. **Given** a pull request or push to a branch, **When** GitHub Actions runs, **Then** it runs the same checks against a Postgres service and reports pass or fail.
3. **Given** a style violation or type error, **When** the gate runs, **Then** it exits non-zero and names the failing check.

---

### User Story 2 - Tests run against Postgres in UTC (Priority: P1)

Tests use a real Postgres database so money and constraint behaviour matches production, and all times are stored in UTC.

**Why this priority**: billing days are UTC; constraint-based correctness needs Postgres.

**Independent Test**: run the Pest suite and inspect connection and a stored timestamp.

**Acceptance Scenarios**:

1. **Given** the test environment, **When** Pest runs, **Then** it uses the `pixelforge_test` Postgres database, never SQLite.
2. **Given** the application timezone, **When** a record is created, **Then** its timestamps are stored as `timestamptz` and the app timezone is UTC.

---

### User Story 3 - Visitor registers and logs in without email verification (Priority: P1)

**Why this priority**: assessors must reach the app without email setup.

**Independent Test**: register a user and open an authenticated page.

**Acceptance Scenarios**:

1. **Given** a visitor, **When** they register with name, email, and password, **Then** they are logged in and can open authenticated pages without verifying email.
2. **Given** a registered user, **When** they log out and log in again, **Then** they reach the dashboard.

---

### User Story 4 - Owner promotes an admin from the command line (Priority: P2)

**Why this priority**: the reviewer and admin report need an admin flag; there is no admin UI.

**Independent Test**: run the command for an existing and a missing email.

**Acceptance Scenarios**:

1. **Given** a user with email X, **When** `php artisan user:make-admin X` runs, **Then** that user's `is_admin` becomes true and the command reports success.
2. **Given** no user with email X, **When** the command runs, **Then** it exits non-zero with a clear message and changes nothing.
3. **Given** a user who is already admin, **When** the command runs, **Then** it succeeds without error (idempotent).
4. **Given** a regular user, **When** they register, **Then** `is_admin` is false.

---

### User Story 5 - User deletes their account without losing financial history (Priority: P2)

**Why this priority**: privacy deletion must not break the money record.

**Independent Test**: create a user with a generation and credit record, delete the account, check data.

**Acceptance Scenarios**:

1. **Given** a logged-in user, **When** they confirm account deletion with their password, **Then** their name, email, and password are wiped (anonymized), they are logged out, and they can no longer log in.
2. **Given** the deleted user had generations and credit records, **When** deletion completes, **Then** those rows remain and still reference the (anonymized) user row.
3. **Given** the anonymized user, **When** anyone attempts to log in with the old email and password, **Then** login fails.
4. **Given** a deleted user's old email, **When** a new visitor registers with it, **Then** registration succeeds (the email is freed).

---

### User Story 6 - Pixelforge settings come only from the environment (Priority: P2)

**Why this priority**: secrets must never be in code, and later specs need one place to read them.

**Independent Test**: set env values, read the config; unset them, run the app.

**Acceptance Scenarios**:

1. **Given** env values for base URL, API key, and webhook secret, **When** the application reads `config('services.pixelforge')`, **Then** it returns those values.
2. **Given** no values set, **When** the app boots, **Then** the base URL defaults to `https://pixelforge.promptedit.dev/v1` and the key and secret are null; the app still boots and tests pass.
3. **Given** the repository, **When** searched, **Then** no real key or secret appears in tracked files, and `.env.example` lists the variable names with empty values.

---

### User Story 7 - Themes are driven by design tokens (Priority: P3)

**Why this priority**: the retro-futurist theme is designed later (005); the foundation provides the hook.

**Independent Test**: toggle the light and dark mode and inspect token values.

**Acceptance Scenarios**:

1. **Given** the app, **When** light or dark mode is active (system preference or user toggle), **Then** colors come from named design tokens defined once for each mode.
2. **Given** the placeholder tokens, **When** the theme is later replaced, **Then** only the token definitions need to change.

### Edge Cases

- Changing the account email requires the current password and revokes other sessions and remember tokens. Password reset revokes all sessions.
- `user:make-admin` with a malformed or differently-cased email: match case-insensitively; report not found if absent.
- Deleting an account while a generation is in flight: the anonymization must not remove or orphan the generation; later specs settle it normally.
- Two users deleted: anonymized emails must not collide with each other or with real emails (unique placeholder per user).
- Deleting the only admin: allowed; admin flag is cleared on anonymization.
- Missing Pixelforge env in CI: gate passes without real keys; no test makes a real network call.
- `composer audit` or `npm audit` reports a vulnerability: the gate fails and prints it (no silent ignore).
- Timestamps written by the app while the server timezone differs from UTC: stored values remain UTC.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: The application timezone MUST be UTC and all timestamp columns MUST be `timestamptz`.
- **FR-002**: Tests MUST run against a Postgres database (`pixelforge_test`), not SQLite.
- **FR-003**: Email verification is OFF; 2FA and passkeys are not offered (owner decision 2026-11-29: no mail provider; removing second factors makes password reset a full reclaim)
- **FR-004**: Users MUST have a boolean `is_admin` flag, default false, not mass-assignable from user input.
- **FR-005**: The `user:make-admin {email}` command MUST set `is_admin` true for the matching user, be idempotent, and fail with a non-zero exit and message for an unknown email.
- **FR-006**: Account deletion MUST anonymize the user: wipe name, email, and password, clear `is_admin`, invalidate sessions and remember tokens, and prevent any further login.
- **FR-007**: Account deletion MUST NOT delete or alter the user's generations or credit records, and those rows MUST keep referencing the user row (no cascading delete).
- **FR-008**: Pixelforge settings (base URL, API key, webhook secret) MUST be read from environment variables via `config/services.php` and MUST NOT appear in tracked files or logs.
- **FR-009**: `.env.example` MUST list the Pixelforge variables with empty or safe default values.
- **FR-010**: Light and dark themes MUST be defined as named design tokens (placeholder values), with the theme switchable by system preference or user choice.
- **FR-011**: A GitHub Actions workflow MUST run Pest (with a Postgres service), Pint, Larastan level 6 or higher (currently 7), vue-tsc, composer audit, and npm audit on push and pull request.
- **FR-012**: A `quality-gate` composer script MUST run the same checks locally and fail if any check fails.
- **FR-013**: No new Composer or npm packages beyond the starter kit and the checks above may be added without owner approval.

### Key Entities

- **User**: person with name, email, password, `is_admin`; anonymizable; owns generations and credit records.
- **Pixelforge settings**: base URL, API key, webhook secret; read-only configuration, not stored in the database.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: One command runs every check and returns a single pass or fail result.
- **SC-002**: A pull request shows a CI result for all six checks within 10 minutes.
- **SC-003**: 100% of tests run against Postgres; zero use SQLite.
- **SC-004**: After account deletion, 0 personal fields remain on the user row and 100% of generation and credit rows remain.
- **SC-005**: A search of tracked files finds 0 real secrets.

## Assumptions

- The starter kit's existing auth pages (register, login, settings, delete account) are reused and adjusted, not rebuilt.
- Design tokens are placeholders; the final retro-futurist look is specified in 005-history-ui.
- Generations and credit tables do not exist yet (002 and 003); FR-007 is verified in this spec with a minimal test table or deferred assertion, and enforced by foreign keys without cascade when those tables are created.
- The reviewer account is created in 007-deploy-reviewer, using the admin flag from this spec.

## Out of Scope

- 002-money: money math, estimates, credits ledger.
- 003-generate: generate page, Pixelforge client, submit flow.
- 004-webhooks: webhook endpoint, signature verification, event handling.
- 005-history-ui: history page, live status, final theme.
- 006-balances-security: buy credits, balances, throttling, headers, SECURITY.md.
- 007-deploy-reviewer: Laravel Cloud deploy, reviewer account, README.
- 008-admin-report: admin report and CSV export.
- Refunds and real payments (credit purchase is always fake).
- Email sending, password-reset email setup, social login.

## Open questions

None.

Wayfinder regenerates route types during `npm run build`; run the build before `vue-tsc`.
