# Feature Specification: Deploy and Reviewer

**Feature Branch**: `007-deploy-reviewer`
**Created**: 2026-11-29
**Status**: Draft

**Input**: User description: "Make the app deployable on Laravel Cloud and reviewable: production config (hibernation, managed queue, private bucket, serverless Postgres, mail, trusted proxies), a `reviewer:create --examples` Artisan command, a deploy checklist (docs/deploy.md) and the README outline. Only app code: the command and the trusted-proxy line."

## Glossary

(Terms from 001-006 apply: Generation, Hold, Ledger, Catch-up.)

- **Reviewer**: a verified admin account with $10 that the assessment reviewer logs into.
- **Example run**: a real generation submitted through the normal create path with one test keyword, so it also exists at Pixelforge and in `/v1/usage`.
- **Cloud**: Laravel Cloud, Starter plan, environment `*.laravel.cloud`.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Create the reviewer account (Priority: P1)

The owner runs `php artisan reviewer:create` once on Cloud and gets a working login for the assessment reviewer.

**Why this priority**: the submission is unreviewable without a login that has credits and admin pages.

**Independent Test**: Pest feature test on the Postgres test database.

**Acceptance Scenarios**:

1. **Given** no such user, **When** the command runs with `--email=reviewer@example.com`, **Then** a user exists with `is_admin` true, `email_verified_at` set, a 1,000-cent ledger `topup` (key `reviewer`), and the output shows the password once.
2. **Given** `REVIEWER_PASSWORD` is set, **Then** that password is used and is not printed.
3. **Given** it is not set, **Then** a random 24-character password is generated, printed once, and stored only as a hash.
4. **Given** the user already exists, **When** the command runs again, **Then** it is an update: stays admin and verified, no second top-up (ledger key makes it idempotent), and the password changes only if `REVIEWER_PASSWORD` is set or `--reset-password` is passed.
5. **Given** an anonymized or invalid email, **Then** the command fails with a clear message and writes nothing.

---

### User Story 2 - Real example generations (Priority: P1)

With `--examples` the command submits real generations through `CreateGeneration`, one per keyword `[succeed]`, `[fail]`, `[duplicate]`, `[slow]`, so the deployed app has history that matches Pixelforge `/v1/usage`.

**Why this priority**: the assessment says reviewers compare the deployed numbers with Pixelforge records; fake rows would never match.

**Independent Test**: `Http::fake` for Pixelforge, sync queue; assert four generations, the `CreateGeneration` path used, no direct inserts.

**Acceptance Scenarios**:

1. **Given** the reviewer exists, **When** run with `--examples`, **Then** four generations are created for the reviewer through the normal action (hold, idempotency key, queued submit), each prompt containing exactly one keyword, using the cheapest size and quality.
2. **Given** the max-2-in-flight rule, **Then** the command submits two, waits (bounded, default 300 s) until one finishes, submits the next, and never bypasses the rule.
3. **Given** the wait times out, **Then** it prints which keywords were not submitted and exits non-zero; running again submits only the missing ones.
4. **Given** the reviewer already has a generation for a keyword (any status except failed with `unknown_outcome`), **Then** it is skipped, so re-running never spends credits twice.
5. **Given** the command runs without `--examples`, **Then** no generation is created.
6. **Given** Pixelforge is unreachable, **Then** the existing 003 retry and 1 hour give-up rules apply; the command does not invent states.

---

### User Story 3 - Deploy on Laravel Cloud (Priority: P1)

The owner follows `docs/deploy.md` in order and ends with a live app whose webhooks, queue, images, mail and reviewer all work.

**Why this priority**: the deployed URL is a submission requirement.

**Independent Test**: the smoke tests in `docs/deploy.md` run by the owner (manual, marked `[owner]`).

**Acceptance Scenarios**:

1. **Given** the checklist is followed, **When** "Send test event" is pressed in the Pixelforge dashboard, **Then** the app answers 200.
2. **Given** a `[duplicate]` run, **Then** the history shows one charge and the ledger shows one settle.
3. **Given** all four example runs finished, **Then** the in-app totals equal Pixelforge `/v1/usage` for the prod key (nanodollars exact).
4. **Given** the app has been asleep, **When** a webhook arrives, **Then** it wakes, answers 200, and the queued job runs on the managed queue.
5. **Given** a user registers with a fresh email, **Then** the verification email arrives and the link verifies the account.
6. **Given** a request through the Cloud load balancer, **Then** `request()->secure()` is true, generated URLs are https and throttles use the client IP.

---

### User Story 4 - README outline (Priority: P2)

A README skeleton exists with the sections listed in the plan, for the owner to write in his own voice.

**Independent Test**: reviewing the headings against FR-010.

### Edge Cases

- Reviewer email equals an existing normal user: command updates it to admin only with `--force`; otherwise refuses.
- Password in `REVIEWER_PASSWORD` shorter than the app's password rule: fail before writing.
- Pricing down during `--examples`: `CreateGeneration` throws; the command reports it and stops; nothing partial besides already created rows.
- Hibernated database wakes slowly: command's first query may take a second; no special handling.
- Credits less than the estimate maximum for a keyword: the 006 insufficient-credits rule applies; the command reports it.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: `reviewer:create {--email=} {--reset-password} {--force} {--examples} {--timeout=300}`. Email defaults to config `reviewer.email` (env `REVIEWER_EMAIL`); error if neither.
- **FR-002**: The reviewer MUST be `is_admin`, `email_verified_at` set, and funded only through `CreditLedger::topup(user, 1000, 'reviewer')`.
- **FR-003**: Password comes from `REVIEWER_PASSWORD` (via config) or a generated one printed once. It MUST NOT be a command argument, be logged, or appear in any committed file. Printing happens only when generated.
- **FR-004**: `--examples` MUST create generations only through `CreateGeneration`; no direct model insert, no factory, no seeded rows in any environment.
- **FR-005**: Example prompts: `[succeed] ...`, `[fail] ...`, `[duplicate] ...`, `[slow] ...` with a short fixed sentence; size and quality the cheapest in the `Size` and `Quality` enums.
- **FR-006**: The command MUST respect the 2-in-flight rule by waiting with `Sleep::for`, bounded by `--timeout`.
- **FR-007**: Re-running MUST NOT duplicate users, top-ups or example generations.
- **FR-008**: Trusted proxies MUST be configured so Cloud's forwarded headers are honoured (`trustProxies(at: '*')`; the app is reachable only through Cloud's load balancer).
- **FR-009**: No new Composer package except the two Cloud requires (see Open questions 1): `aws/aws-sdk-php` (managed queue) and `league/flysystem-aws-s3-v3` (bucket). Mail uses the built-in SMTP transport.
- **FR-010**: `docs/deploy.md` MUST list: ordered steps, env var table (name, where it comes from, secret yes/no), smoke tests, rollback and failure notes. README outline sections: what and why; decisions (nanodollars and cent rounding, idempotency, forward-only states, webhooks queued, hibernation trade-off, security hardening story, patterns used: Laravel filesystem factory/adapter, Eloquent factories, enums); run locally; tests; deploy; known limits.
- **FR-011**: Nothing in this spec creates cloud resources or pushes; the owner performs every `[owner]` step.
- **FR-012**: Local, CI and tests keep the current defaults (database queue, local disk, log mailer).

### Key Entities

- **Reviewer** (a `User` with `is_admin`), **Ledger entry** (`topup`, key `reviewer`), **Generation** (example runs). No new tables.

## Success Criteria *(mandatory)*

- **SC-001**: Command tests cover create, update, idempotent re-run, env password, generated password printed once, bad email, `--examples` four keywords through `CreateGeneration`, in-flight wait, timeout, skip existing.
- **SC-002**: A trusted-proxy test proves `https` and client IP are honoured.
- **SC-003**: `composer quality-gate` green; the diff contains one command, one config file, one middleware line, tests, and docs.
- **SC-004**: After the owner's deploy: all smoke tests in `docs/deploy.md` pass and the in-app total equals `/v1/usage`.
- **SC-005**: `git grep` finds no password, key or secret in the repo.

## Assumptions

- 003 provides `CreateGeneration`, 006 provides `CreditLedger::topup`, 004 provides the webhook route and catch-up job, 005 provides the `generation_images_disk` config key.
- Env names `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` come from 003/004; confirm when merging.
- The Cloud app URL is only known after the first deploy, so the webhook URL is registered afterwards.
- Starter plan limits (one managed queue, 3 workers, 1 CU Postgres) are enough.

## Open questions

1. **New packages**: Cloud documents that managed queues need `aws/aws-sdk-php` and buckets need `league/flysystem-aws-s3-v3`. Constitution V needs your approval. Recommendation: approve both (platform requirements, no alternative).
2. **Mail provider**: Resend free tier (100 mails per day) over its SMTP endpoint needs a verified sending domain to mail arbitrary recipients; without a domain it only reaches your own address. Do you own a domain? If not, Brevo free (300 per day, single verified sender) works without one. Recommendation: Resend with a domain, else Brevo; both via plain `MAIL_*`.
3. **Reviewer email**: which address (for the Pixelforge email field it is your account email, separate from this)? Suggest `reviewer@<your domain>` or a plus address of yours.
4. **Reviewer password delivery**: printed once at creation; you then put it in the submission note. OK?
5. **Example prompts**: fixed neutral sentence ("a small brass key on a felt table") fine?
6. **Region**: one region for compute, Postgres and bucket (it cannot be changed for the bucket). Recommendation: US East (N. Virginia), nearest to Guatemala and likely to Pixelforge. Confirm.
