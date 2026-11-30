# Pixelforge

Pixelforge is an image generation app built for the [Pixelforge assessment API](https://pixelforge.promptedit.dev). Users see an estimate before submitting, follow each generation in history, and pay from an append-only credit ledger. Admins can inspect provider costs and webhook deliveries.

## Decisions

### Money in nanodollars and cents

Provider costs use integer nanodollars: one dollar is 1,000,000,000 nanodollars. Frozen rates and actual token usage reproduce the provider total without floating point arithmetic. The user charge adds 25% and rounds up to a whole cent. Submission holds the maximum estimate. Success releases the hold and records the charge; failure releases it and charges zero.

### Idempotency

Each generation UUID is also its provider idempotency key. Retries reuse the same body and key. Unique database constraints prevent duplicate webhook events, charges, hold releases and keyed top-ups. The reviewer command funds the account once with ledger key `reviewer`.

### Forward-only states

Generations move from queued to processing to succeeded or failed. Internal pending and submitting states track dispatch and uncertain outcomes; submitting displays "Confirming…". One state applier rejects stale transitions and prevents final states from changing. A network timeout cannot prove failure, so the job replays the same submission to resolve it.

### Queued webhooks

The webhook endpoint checks the signature and timestamp, stores the event, and queues its processing before acknowledging delivery. Duplicate deliveries return success without applying money twice. Request-triggered catch-up repairs missed events and resolves stuck submissions. Unresolved outcomes give up after one hour with zero charge.

### Hibernation

Production uses Laravel Cloud hibernation and Serverless Postgres to reduce idle cost. The first request waits for compute and database wake-up. Managed queues run on separate compute and continue while the app sleeps. There is no scheduler or cron; catch-up starts from requests.

### Security hardening

Security reviews found account pre-hijacking and second-factor recovery problems in the starter kit. The hardening work added ownership checks, throttles, security headers, safe error messages, signed webhook validation and an audit ledger. Password resets revoke sessions and remember tokens. Email changes require the current password and revoke other sessions. Account deletion anonymizes the user while retaining money records.

[ADR 0001](docs/adr/0001-no-email-verification-no-second-factors.md) records the decision to remove email verification, 2FA and passkeys for this MVP. There is no mail provider. Password reset links reach server logs only. [SECURITY.md](SECURITY.md) maps implemented controls and accepted limits to ISO 27001 Annex A using "aligned with", without claiming certification.

## Design patterns

Laravel's filesystem manager acts as a factory for configured disks. Its filesystem adapters let the same `Storage::disk` calls use local storage in development and private S3-compatible storage on Cloud. `GenerationImage::for()` is a static factory method that checks the viewer and returns the permitted image representation.

Eloquent factories construct isolated test records. Enums constrain generation states, sizes, quality and credit kinds. Laravel's container supplies the pricing source, generation action and ledger. One state applier owns transitions and settlement, so webhook processing and catch-up follow the same rules.

## Run locally

Use PHP 8.3+, Composer, Node.js and PostgreSQL 17. Install dependencies with `composer install` and `npm ci`. Copy `.env.example` to `.env`, configure a local PostgreSQL database and development Pixelforge credentials, then run:

```sh
php artisan key:generate
php artisan migrate
npm run build
composer dev
```

The local defaults use a database queue, local private images and log mail. `composer dev` starts the development services. Use a separate Pixelforge key for development so production usage stays comparable. No verification email is required after registration; new users receive 100 cents.

## Tests

Create a separate PostgreSQL test database. Tests use `Http::fake` for Pixelforge; live API tests are excluded by default. Never point the test connection at development or production data.

```sh
DB_DATABASE=pixelforge_test_007 php artisan test
npm run build
DB_DATABASE=pixelforge_test_007 composer quality-gate
```

Set `DB_USERNAME`, `DB_PASSWORD` and `DB_HOST` for your local PostgreSQL installation if needed. The quality gate runs frontend formatting, lint and type checks, Pint, Larastan, Pest and dependency audits. Concurrency tests use separate database connections to exercise money and delivery races.

## Deploy

Follow [the deploy checklist](docs/deploy.md). Only the owner creates resources, deploys, or pushes code. Production uses a managed queue, private bucket, Serverless Postgres and `TRUSTED_PROXIES=*` behind Cloud's edge.

After queue and webhook smoke tests pass, run:

```sh
php artisan reviewer:create --examples
```

The default login is `reviewer@pixelforge.test`; `REVIEWER_EMAIL` can override it. This email is reserved against registration and profile email changes. The command grants admin access and tops up $10 once. It prints a generated 24-character password once. If `REVIEWER_PASSWORD` is configured, it uses that password without printing it. Re-runs preserve the password unless configured or `--reset-password` is passed. Promoting an existing normal account requires `--force` and always resets its password. Every successful run revokes the reviewer's sessions and remember token.

Examples use `1024x1024` and `low`, the cheapest combination in the pricing table. Each uses "A lighthouse on a cliff at dawn, oil painting" plus one of `[succeed]`, `[fail]`, `[duplicate]`, `[slow]`. They run through the normal generation action and hold credits. The command waits up to 300 seconds for slots, never exceeding two in flight. A timeout reports missing keywords and exits unsuccessfully; re-run to submit only missing examples. Failed `unconfirmed_submit` examples may be retried. Use `--timeout=<seconds>` to change the wait bound.

## Known limits

This is an assessment MVP. There are no real payments, email delivery, second factors, passkeys, scheduler or multi-region deployment. Password recovery needs an operator to read the log-only reset link. Reviewer passwords can instead be reset with the command. Do not run reviewer commands concurrently for the same email.

Hibernation adds first-request latency. Without traffic, request-triggered catch-up waits for the next request. Remote API outages may leave submissions confirming until recovery or the one-hour limit. Production bucket routing, webhook wake-up and exact provider usage must be checked by the owner on Cloud.

## Screenshots and GIF

Screenshots and a short generation-flow GIF will be added after the owner deploys and verifies the app.

## Admin report

Admins can open **Report** in the sidebar at `/admin/report`. Choose up to 92 inclusive UTC days, defaulting to the last seven days ending today. Daily and per-user tables show billed charges, exact provider costs and profit, including anonymized users. Only succeeded generations count, on their provider completion day.

Each page request checks Pixelforge `/v1/usage` without caching. Daily and range totals show exact differences; daily differences with a matching range total say "possible midnight shift". Missing or failed usage leaves the comparison unavailable while local figures remain visible. Download each table as a separate CSV; user exports protect names and emails against spreadsheet formulas. The report is read-only and uses the existing admin gate.
