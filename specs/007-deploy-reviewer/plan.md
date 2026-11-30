# Implementation Plan: Deploy and Reviewer

**Branch**: `007-deploy-reviewer` | **Date**: 2026-11-29 | **Spec**: [spec.md](spec.md)

## Summary

One Artisan command (own code, test-first), one config file, two small classes, two Composer requires the platform demands (approved), and docs. Proxy trust is an env value only (004 already wired it). Everything else is Cloud dashboard configuration done by the owner from `docs/deploy.md`. No cron, no new tables, no interfaces.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44
**Dependencies**: framework; `aws/aws-sdk-php` and `league/flysystem-aws-s3-v3` (approved)
**Storage**: Serverless Postgres 17 (Cloud); private R2 bucket; no schema change; `MAIL_MAILER=log` everywhere
**Testing**: Pest on Postgres; `Http::fake`, `Sleep::fake`, sync queue
**Target Platform**: Laravel Cloud Starter, hibernation on
**Constraints**: no secrets in repo; defaults for local, CI and tests unchanged

## Constitution Check

| Principle | Status |
|---|---|
| I Money | Reviewer funded once through `CreditLedger` (idempotency key), no direct ledger inserts. |
| II Idempotency | Re-running the command changes nothing twice (user by email, topup by key, example by keyword). |
| III Resilience | Examples go through 003, so retries and 1 hour give-up apply; webhook failure is repaired by catch-up. |
| IV Test-first | Command and proxy behaviour tested before code; deploy steps are checklists. |
| V Simplicity | Two packages justified by the platform and approved; no mail provider (ADR 0001); no scheduler. |
| VI Security | Prod key, webhook secret, DB, bucket and reviewer password live only in Cloud env; password printed once; `APP_DEBUG=false`; secure cookies. |
| VII UX | No email flows; register and sign in work at once. |
| VIII Theme | No UI change. |

## Project Structure

```text
app/Console/Commands/CreateReviewer.php   # reviewer:create (thin: parse options, call the two helpers below)
app/Reviewer/ReviewerAccount.php          # upsert user, admin, topup; returns [User, ?password]
app/Reviewer/ExampleRuns.php              # submit one generation per keyword via CreateGeneration, wait for slots
config/reviewer.php                       # email, password from env (env() only here)
tests/Feature/Reviewer/{CreateReviewerTest,ExampleRunsTest}.php
tests/Feature/TrustedProxiesTest.php     # trustedproxy.proxies '*' honours https and client IP; empty does not
docs/deploy.md  README.md (outline only)
```

Why two small classes: the command stays I/O only (single responsibility); `ReviewerAccount` and `ExampleRuns` are testable without console parsing. The keyword list is a constant array (`['[succeed]','[fail]','[duplicate]','[slow]']`); no enum, no config.

## Design

`ReviewerAccount::ensure(string $email, ?string $password, bool $reset, bool $force): array`
1. Validate email (`filter_var`, not ending `@invalid`, not an anonymized user). Existing non-admin user without `--force` throws. Password at least the app rule.
2. Password: given value, else generated (`Str::password(24)`) only when creating or `--reset-password`; update existing keeps hash otherwise. Returns the plain password only when generated.
3. `forceFill(is_admin)->save()` in a transaction, then `CreditLedger::topup($user, 1000, 'reviewer')`.

`ExampleRuns::submit(User, int $timeoutSeconds): array{submitted: string[], skipped: string[], missing: string[]}`
- For each keyword: skip if the user already has a generation whose prompt starts with the keyword; else wait until `$user->generations()->inFlight()->count() < 2` (`Sleep::for(2)->seconds()`, until deadline), then `CreateGeneration` with `Size::Square` and `Quality::Low` (enums on main have no `cheapest`; confirm Square/Low are cheapest in the pricing table, no helper). Timeout leaves the rest in `missing`.
- Catches the 006 insufficient-credits error and the pricing-unavailable error (check class names on main/006 at T002), adds to `missing` with the reason.

Trusted proxies: nothing to code. `bootstrap/app.php` has `trustProxies(headers: ...)`, `config/trustedproxy.php` reads `TRUSTED_PROXIES`; prod value `*` (rationale in FR-008).

Config: `config/reviewer.php` returns `['email' => env('REVIEWER_EMAIL'), 'password' => env('REVIEWER_PASSWORD')]`.

## Production configuration (Cloud, owner sets)

| Area | Setting |
|---|---|
| Compute | App cluster, smallest, hibernation on (sleep after 5 min idle), region US East (N. Virginia) |
| Queue | one managed queue, default, Flex 256 MiB, 1 to 3 workers; Cloud sets `QUEUE_CONNECTION=cloud` |
| Scheduler | none (catch-up is request-triggered, 004) |
| Database | Serverless Postgres 17, 0.25 to 1 CU, scale to zero 5 min, PITR 1 day, `DB_HOST` pooler variant |
| Bucket | Laravel Object Storage, private, disk name `generation_images` (matches `config/filesystems.php`), `GENERATION_IMAGES_DISK=generation_images`; verify not shadowed by the local disk of the same name (Open question 2) |
| Cache and session | `database` (as today); no Valkey (cost) |
| Mail | `MAIL_MAILER=log`; no provider. Forgot-password links reach logs only (accepted limit) |
| App | `APP_NAME=Pixelforge`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<app>.laravel.cloud`, `APP_KEY` generated by Cloud or `php artisan key:generate --show`, `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=info` |
| Pixelforge | `PIXELFORGE_API_KEY` (prod key), `PIXELFORGE_WEBHOOK_SECRET` (secrets), `PIXELFORGE_BASE_URL` (default fine; set only to override) |
| Proxies | `TRUSTED_PROXIES=*` (Cloud's edge is the only way in) |
| Reviewer | `REVIEWER_EMAIL`, `REVIEWER_PASSWORD` (optional) |
| Deploy commands | `php artisan migrate --force` only |

Trade-off to document: first request after sleep costs a cold start (under 500 ms compute plus DB wake); a webhook while asleep wakes the app, which answers 200 inside Pixelforge's timeout; jobs run on the managed queue regardless.

## README outline (written by the owner)

1. What it is and why (one paragraph, assessment link).
2. Decisions: money in nanodollars and cent rounding; idempotency; forward-only states; webhooks stored then queued; hibernation trade-off and why no cron; security hardening story (reviews, ADR 0001 removal of email verification, 2FA and passkeys, throttles, headers, audit).
3. Patterns used: Laravel filesystem factory/adapter (`Storage::disk`), Eloquent factories, enums, container seams, one state applier.
4. Run locally; run tests and quality gate.
5. Deploy (link to `docs/deploy.md`) and the reviewer login note; known limit: no mail, password reset links only in logs.
6. Known limits and out-of-scope list.
7. Screenshots and one GIF.

## Risks

- Webhook registered before secret is set: deliveries 400 until redeploy. Order in the checklist prevents it.
- Cloud edge WAF flags default library User-Agents on server callbacks; if test events fail without an app log line, ask Pixelforge or check the Edge network firewall tab.
- R2 and `visibility`: never set public visibility in the disk config.
- `--examples` before webhooks and queue work: examples still finish via catch-up, but smoke tests should pass first.
