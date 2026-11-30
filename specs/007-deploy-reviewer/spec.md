# Feature Specification: Deploy and Reviewer

**Feature Branch**: `007-deploy-reviewer`
**Created**: 2026-11-29
**Updated**: 2026-11-30 (aligned with ADR 0001: no mail provider)
**Status**: Draft

**Input**: User description: "Make the app deployable on Laravel Cloud and reviewable: production config (hibernation, managed queue, private bucket, serverless Postgres, trusted proxies), a `reviewer:create --examples` Artisan command, a deploy checklist (docs/deploy.md) and the README outline. App code: the command and its config only."

## Glossary

(Terms from 001-006 apply: Generation, Hold, Ledger, Catch-up.)

- **Reviewer**: an admin account with $10 that the assessment reviewer logs into. Created by the command, so graders never need email.
- **Example run**: a real generation submitted through `App\Generations\CreateGeneration` with one test keyword, so it also exists at Pixelforge and in `/v1/usage`.
- **Cloud**: Laravel Cloud, Starter plan, environment `*.laravel.cloud`, region US East.
- `[owner]`: a manual step only the owner clicks or runs.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Create the reviewer account (Priority: P1)

The owner runs `php artisan reviewer:create` once on Cloud and gets a working login for the assessment reviewer.

**Why this priority**: the submission is unreviewable without a login that has credits and admin pages.

**Independent Test**: Pest feature test on the Postgres test database.

**Acceptance Scenarios**:

1. **Given** no such user, **When** the command runs with `--email=<address>`, **Then** a user exists with `is_admin` true, a 1,000-cent ledger `topup` (key `reviewer`, via `CreditLedger::topup`), and the output shows the password once.
2. **Given** `REVIEWER_PASSWORD` is set, **Then** that password is used and is not printed.
3. **Given** it is not set, **Then** a random 24-character password is generated, printed once, and stored only as a hash.
4. **Given** the user already exists, **When** the command runs again, **Then** it is an update: stays admin, no second top-up (ledger key makes it idempotent), and the password changes only if `REVIEWER_PASSWORD` is set or `--reset-password` is passed.
5. **Given** an anonymized or invalid email, **Then** the command fails with a clear message and writes nothing.

---

### User Story 2 - Real example generations (Priority: P1)

With `--examples` the command submits real generations through `CreateGeneration`, one per keyword `[succeed]`, `[fail]`, `[duplicate]`, `[slow]`, so the deployed app has history that matches Pixelforge `/v1/usage`.

**Why this priority**: the assessment says reviewers compare the deployed numbers with Pixelforge records; fake rows would never match.

**Independent Test**: `Http::fake` for Pixelforge, sync queue; assert four generations, the `CreateGeneration` path used, no direct inserts.

**Acceptance Scenarios**:

1. **Given** the reviewer exists, **When** run with `--examples`, **Then** four generations are created for the reviewer through the normal action (hold, idempotency key, queued submit), each prompt containing exactly one keyword, using `Size::Square` and `Quality::Low` (confirm these are the cheapest in the pricing table at T002).
2. **Given** the max-2-in-flight rule, **Then** the command submits two, waits (bounded, default 300 s) until one finishes, submits the next, and never bypasses the rule (it checks the user's `inFlight()` count before each call instead of relying on the validation exception).
3. **Given** the wait times out, **Then** it prints which keywords were not submitted and exits non-zero; running again submits only the missing ones.
4. **Given** the reviewer already has a generation for a keyword (any status except failed with `unknown_outcome`), **Then** it is skipped, so re-running never spends credits twice.
5. **Given** the command runs without `--examples`, **Then** no generation is created.
6. **Given** Pixelforge is unreachable, **Then** the existing 003 retry and 1 hour give-up rules apply; the command does not invent states.

---

### User Story 3 - Deploy on Laravel Cloud (Priority: P1)

The owner follows `docs/deploy.md` in order and ends with a live app whose webhooks, queue, images and reviewer all work.

**Why this priority**: the deployed URL is a submission requirement.

**Independent Test**: the smoke tests in `docs/deploy.md` run by the owner (manual, marked `[owner]`).

**Acceptance Scenarios**:

1. **Given** the checklist is followed, **When** "Send test event" is pressed in the Pixelforge dashboard, **Then** the app answers 200 at `https://<app>.laravel.cloud/webhooks/pixelforge`.
2. **Given** a `[duplicate]` run, **Then** the history shows one charge and the ledger shows one settle.
3. **Given** all four example runs finished, **Then** the in-app totals equal Pixelforge `/v1/usage` for the prod key (nanodollars exact).
4. **Given** the app has been asleep, **When** a webhook arrives, **Then** it wakes, answers 200, and the queued job runs on the managed queue.
5. **Given** a user registers with a fresh email, **Then** the account works immediately (no verification email, ADR 0001) and shows the 100-cent signup credit.
6. **Given** a request through Cloud's edge, **Then** `request()->secure()` is true, generated URLs are https and throttles use the client IP (`TRUSTED_PROXIES=*`, see FR-008).

---

### User Story 4 - README outline (Priority: P2)

A README skeleton exists with the sections listed in the plan, for the owner to write in his own voice.

**Independent Test**: reviewing the headings against FR-010.

### Edge Cases

- Reviewer email equals an existing normal user: command updates it to admin only with `--force`; otherwise refuses.
- Password in `REVIEWER_PASSWORD` shorter than the app's password rule: fail before writing.
- Pricing down during `--examples`: `CreateGeneration` throws; the command reports it and stops; nothing partial besides already created rows.
- Hibernated database wakes slowly: the command's first query may take a second; no special handling.
- Credits less than the estimate maximum for a keyword: the 006 insufficient-credits rule applies; the command reports it.
- Forgot-password links are written to the log only (`MAIL_MAILER=log`, accepted limit, ADR 0001); the reviewer password is never reset by mail, only by `--reset-password`.
- Cloud's edge WAF may flag server-to-server callbacks with a default library `User-Agent`; if Pixelforge test events fail with no app log line, this is the suspect (documented in Cloud's network page).

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: `reviewer:create {--email=} {--reset-password} {--force} {--examples} {--timeout=300}`. Email defaults to config `reviewer.email` (env `REVIEWER_EMAIL`); error if neither.
- **FR-002**: The reviewer MUST be `is_admin` and funded only through `CreditLedger::topup($user, 1000, 'reviewer')` (006). No email verification field is involved (ADR 0001).
- **FR-003**: Password comes from `REVIEWER_PASSWORD` (via config) or a generated one printed once. It MUST NOT be a command argument, be logged, or appear in any committed file. Printing happens only when generated. No second factor is forced on admins (006 R1).
- **FR-004**: `--examples` MUST create generations only through `App\Generations\CreateGeneration::create`; no direct model insert, no factory, no seeded rows in any environment.
- **FR-005**: Example prompts: `[succeed] ...`, `[fail] ...`, `[duplicate] ...`, `[slow] ...` with a short fixed sentence; `Size::Square` and `Quality::Low`.
- **FR-006**: The command MUST respect the 2-in-flight rule by waiting with `Sleep::for`, bounded by `--timeout`.
- **FR-007**: Re-running MUST NOT duplicate users, top-ups or example generations.
- **FR-008**: Proxy trust needs no code change: `bootstrap/app.php` already calls `trustProxies(headers: ...)` and `config/trustedproxy.php` reads `TRUSTED_PROXIES` (004). Production sets `TRUSTED_PROXIES=*`. Cloud publishes no trusted-proxy page or IP range for inbound traffic; its network page says "Your applications run in private networks, and the public can reach them only through the Cloud Edge Network." so every hop that can reach the app is Cloud's own, and `*` is safe (Laravel's own docs recommend `*` when a cloud provider's balancer IPs are unknown). The outbound IP list on that page is for allowlisting the app's outgoing requests and MUST NOT be used as the proxy list.
- **FR-009**: Composer packages approved by the owner: `aws/aws-sdk-php` (managed queue) and `league/flysystem-aws-s3-v3` (bucket). No mail package, no other new package.
- **FR-010**: `docs/deploy.md` MUST list: ordered steps with every manual step marked `[owner]`, an env var table (name, where it comes from, secret yes/no), smoke tests, rollback and failure notes. README outline sections: what and why; decisions (nanodollars and cent rounding, idempotency, forward-only states, webhooks queued, hibernation trade-off, security hardening story, patterns used: Laravel filesystem factory/adapter, Eloquent factories, enums); run locally; tests; deploy; known limits (including no email and log-only password resets).
- **FR-011**: Nothing in this spec creates cloud resources or pushes; the owner performs every `[owner]` step. The GitHub repo `Quisui/pixelforge` (public) already exists; `main` is pushed only after the owner approves.
- **FR-012**: Local, CI and tests keep the current defaults (database queue, local disk, log mailer). Production also uses `MAIL_MAILER=log`; there is no mail provider anywhere.
- **FR-013**: No scheduler and no cron. Catch-up is request-triggered (004).

### Key Entities

- **Reviewer** (a `User` with `is_admin`), **Ledger entry** (`topup`, key `reviewer`), **Generation** (example runs). No new tables.

## Success Criteria *(mandatory)*

- **SC-001**: Command tests cover create, update, idempotent re-run, env password, generated password printed once, bad email, `--examples` four keywords through `CreateGeneration`, in-flight wait, timeout, skip existing.
- **SC-002**: A test proves `https` and the client IP are honoured when `trustedproxy.proxies` is `*`, and not honoured when empty.
- **SC-003**: `composer quality-gate` green; the diff contains one command, one config file, two small classes, tests, and docs.
- **SC-004**: After the owner's deploy: all smoke tests in `docs/deploy.md` pass and the in-app total equals `/v1/usage`.
- **SC-005**: `git grep` finds no password, key or secret in the repo.

## Assumptions

- On main: `CreateGeneration` (003, `app/Generations/CreateGeneration.php`), webhook route `POST /webhooks/pixelforge` (004, `routes/webhooks.php`), `filesystems.generation_images_disk` (env `GENERATION_IMAGES_DISK`, default disk `generation_images`, local driver) (005), `config/services.php` keys `PIXELFORGE_BASE_URL` (default `https://pixelforge.promptedit.dev/v1`), `PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`.
- 006 (in progress, not merged) provides `CreditLedger::topup(User, int $cents, string $key): bool`; reviewer funding key `reviewer`, 1,000 cents.
- The Cloud app URL is only known after the first deploy, so the webhook URL is registered afterwards.
- Starter plan limits (one managed queue, 3 workers, 1 CU Postgres) are enough.

## Open questions

1. **Reviewer email**: which address? Suggest `reviewer@example.com`-style or a plus address of the owner; nothing is mailed to it.
2. **Bucket disk shadowing**: the repo already defines a local `generation_images` disk. Verify at deploy (smoke test 4) that attaching the bucket with disk name `generation_images` makes the app use the bucket. If Cloud adds a separately named disk instead, set `GENERATION_IMAGES_DISK` to that name; no code change.
3. **Example prompt**: fixed neutral sentence ("a small brass key on a felt table") fine?

Resolved: packages approved; no mail provider; region US East (N. Virginia); reviewer password printed once or from `REVIEWER_PASSWORD`.
