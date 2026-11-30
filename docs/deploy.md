# Deploying Pixelforge on Laravel Cloud

Starter plan, region US East, hibernation on, managed queue, Serverless Postgres, private bucket, no mail, no scheduler. Steps marked **[owner]** need the Cloud, GitHub or Pixelforge dashboard. Do them in this order; it avoids webhook failures during setup.

## 0. Before you start

- [ ] [owner] `main` has 001 to 007 merged and CI (`tests.yml`) is green. 006 must be merged first (the reviewer is funded through its `CreditLedger::topup`).
- [ ] [owner] Decision made: reviewer email (spec 007 Open questions). Nothing is mailed to it.
- [ ] [owner] You have a **separate production** Pixelforge API key (usage is reported per key, so prod numbers stay clean).

There is no mail provider (ADR 0001): no verification emails, no 2FA, no passkeys. `MAIL_MAILER=log`; forgot-password links only reach the logs (accepted limit). The reviewer account is created by the command, so graders never need mail.

## 1. Repository

- [ ] The repo `Quisui/pixelforge` (public) already exists.
- [ ] [owner] Approve the merge, then push `main`.
- [ ] [owner] Check the repo shows no `.env`, no keys (`git grep -i api_key`).

## 2. Cloud application

- [ ] [owner] New application from `Quisui/pixelforge`, branch `main`, region **US East**, one region for everything (the bucket's cannot change).
- [ ] [owner] Environment `production`: compute smallest, **hibernation on** (sleep after 5 minutes idle). No scheduler: catch-up is request-triggered (004).
- [ ] [owner] Add database: Serverless Postgres 17, 0.25 to 1 CU, scale to zero 5 minutes, PITR 1 day. After attach, set `DB_HOST` to the `-pooler` host.
- [ ] [owner] Add bucket: Laravel Object Storage, **private**, disk name `generation_images`. Set `GENERATION_IMAGES_DISK=generation_images`.
- [ ] [owner] Add managed queue: default, Flex, 256 MiB, 1 to 3 workers.
- [ ] [owner] Deploy command: `php artisan migrate --force`. Build: default (composer install, `npm ci && npm run build`). Composer must include `aws/aws-sdk-php` and `league/flysystem-aws-s3-v3`.

## 3. Environment variables

[owner] sets all of these in the Cloud dashboard.

| Variable | Value | Secret |
|---|---|---|
| `APP_NAME` | `Pixelforge` | no |
| `APP_ENV` | `production` | no |
| `APP_DEBUG` | `false` | no |
| `APP_KEY` | generated (`php artisan key:generate --show`) | yes |
| `APP_URL` | `https://<app>.laravel.cloud` (after first deploy gives the URL) | no |
| `SESSION_SECURE_COOKIE` | `true` | no |
| `LOG_LEVEL` | `info` | no |
| `TRUSTED_PROXIES` | `*` (Cloud: "the public can reach them only through the Cloud Edge Network"; no documented range) | no |
| `MAIL_MAILER` | `log` | no |
| `PIXELFORGE_API_KEY` | prod key | yes |
| `PIXELFORGE_WEBHOOK_SECRET` | set in step 5 | yes |
| `PIXELFORGE_BASE_URL` | omit (default `https://pixelforge.promptedit.dev/v1`) | no |
| `GENERATION_IMAGES_DISK` | `generation_images` | no |
| `REVIEWER_EMAIL` | reviewer login email | no |
| `REVIEWER_PASSWORD` | optional; omit to generate | yes |

Cloud injects `DB_*`, the bucket disk and `QUEUE_CONNECTION=cloud`. `CACHE_STORE` and `SESSION_DRIVER` stay `database`.

## 4. First deploy

- [ ] [owner] Deploy. Open `https://<app>.laravel.cloud`; the login page loads over https.
- [ ] [owner] Set `APP_URL` to the real URL if it was a placeholder; redeploy.

## 5. Webhook

- [ ] [owner] Pixelforge dashboard, the **prod key**: set webhook URL to `https://<app>.laravel.cloud/webhooks/pixelforge`; copy the signing secret.
- [ ] [owner] Put the secret in `PIXELFORGE_WEBHOOK_SECRET`; redeploy.

## 6. Smoke tests (in order, all [owner])

1. [ ] Pixelforge dashboard **Send test event**: the delivery log shows **200**.
2. [ ] Open the app after it slept (wait 6 minutes): it wakes, login page renders; the session cookie is `Secure`.
3. [ ] Register a new user: no email step, signed in at once, 100-cent signup credit shows.
4. [ ] Submit one cheap `[succeed]` generation as that user: status goes queued, processing, succeeded; the image shows (private bucket, signed URL; if it falls back to local storage, see "Images missing"); webhook deliveries show 200. Sleep the app (6 minutes) mid-generation once: the job still completes.
5. [ ] On Cloud, Commands tab: `php artisan reviewer:create --examples`. Save the printed password now; it is shown once (or it is your `REVIEWER_PASSWORD`).
6. [ ] Log in as the reviewer: admin, $10 minus held and charged amounts, four generations (`[succeed]`, `[fail]`, `[duplicate]`, `[slow]`) finished. The command waits for slots (max 2 in flight); if it times out, run it again.
7. [ ] `[duplicate]`: history shows **one** charge; the Pixelforge dashboard shows two deliveries, the second answered 200 as a duplicate. `[fail]`: $0 charged.
8. [ ] Totals: Pixelforge `/v1/usage` for the prod key equals the in-app provider cost, nanodollar exact.

## 7. Submission

- [ ] [owner] Public GitHub repo URL, deployed app URL, Pixelforge account email, reviewer login. Leave the example generations in place; do not delete the app or rotate the prod key.

## If something fails

- Webhook 400: wrong secret or old clock; redeploy after fixing the secret, then use the delivery log "redeliver" action in the Pixelforge dashboard.
- Test event fails with no app log line: Cloud's edge WAF may block a default library `User-Agent`; check the Edge network firewall settings.
- Jobs not running: Queues dashboard (not `queue:failed`); confirm `QUEUE_CONNECTION=cloud` and the queue is deployed.
- Images missing: bucket attached? disk name `generation_images`? never set public visibility on R2. If Cloud named the disk differently, set `GENERATION_IMAGES_DISK` to that name.
- Wrong client IP or http links: check `TRUSTED_PROXIES=*` is set.
- "Too many connections": use the pooler host.
- Forgot password: the link is only in the logs (accepted limit); reset the reviewer with `reviewer:create --reset-password`.
- Stuck generation: it self-repairs through catch-up on the next request, or fails at 1 hour with $0.
