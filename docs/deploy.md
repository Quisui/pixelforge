# Deploying Pixelforge on Laravel Cloud

Starter plan, hibernation on, managed queue, Serverless Postgres, private bucket. Steps marked **you** need the Cloud, GitHub or Pixelforge dashboard. Do them in this order; it avoids webhook failures during setup.

## 0. Before you start

- [ ] main has 001 to 007 merged and CI (`tests.yml`) is green.
- [ ] Decisions made: mail provider and sender, region, reviewer email (spec 007 Open questions).
- [ ] You have a **separate production** Pixelforge API key (usage is reported per key, so prod numbers stay clean).

## 1. Repository

- [ ] `gh repo create Quisui/pixelforge --public --source ~/Herd/pixelforge --push` (only after you OK it).
- [ ] Check the repo shows no `.env`, no keys (`git grep -i api_key`).

## 2. Mail provider

- [ ] Create the account, verify the sending domain (Resend) or the single sender (Brevo).
- [ ] Note SMTP host, port 587, username, password. Resend: host `smtp.resend.com`, user `resend`, password = API key.

## 3. Cloud application

- [ ] New application from `Quisui/pixelforge`, branch `main`, one region for everything.
- [ ] Environment `production`: compute smallest, **hibernation on** (sleep after 5 minutes idle).
- [ ] Add database: Serverless Postgres 17, 0.25 to 1 CU, scale to zero 5 minutes, PITR 1 day. After attach, set `DB_HOST` to the `-pooler` host.
- [ ] Add bucket: Laravel Object Storage, **private**, disk name `generation_images`. Set `GENERATION_IMAGES_DISK=generation_images`.
- [ ] Add managed queue: default, Flex, 256 MiB, 1 to 3 workers.
- [ ] Deploy command: `php artisan migrate --force`. Build: default (composer install, `npm ci && npm run build`).

## 4. Environment variables

| Variable | Value | Secret |
|---|---|---|
| `APP_ENV` | `production` | no |
| `APP_DEBUG` | `false` | no |
| `APP_KEY` | generated (`php artisan key:generate --show`) | yes |
| `APP_URL` | `https://<app>.laravel.cloud` (after first deploy gives the URL) | no |
| `SESSION_SECURE_COOKIE` | `true` | no |
| `LOG_LEVEL` | `info` | no |
| `PIXELFORGE_API_KEY` | prod key | yes |
| `PIXELFORGE_WEBHOOK_SECRET` | set in step 6 | yes |
| `GENERATION_IMAGES_DISK` | `generation_images` | no |
| `MAIL_MAILER` | `smtp` | no |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | from step 2 | password yes |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | verified sender, `Pixelforge` | no |
| `REVIEWER_EMAIL` | reviewer login email | no |
| `REVIEWER_PASSWORD` | optional; omit to generate | yes |

Cloud injects `DB_*`, the bucket disk and `QUEUE_CONNECTION=cloud`. `CACHE_STORE` and `SESSION_DRIVER` stay `database`.

## 5. First deploy

- [ ] Deploy. Open `https://<app>.laravel.cloud`; the login page loads over https.
- [ ] Set `APP_URL` to the real URL if it was a placeholder; redeploy.

## 6. Webhook

- [ ] Pixelforge dashboard, the **prod key**: set webhook URL to `https://<app>.laravel.cloud/webhooks/pixelforge`; copy the signing secret.
- [ ] Put the secret in `PIXELFORGE_WEBHOOK_SECRET`; redeploy.

## 7. Smoke tests (in order)

1. [ ] Pixelforge dashboard **Send test event**: the delivery log shows **200**.
2. [ ] Open the app after it slept (wait 6 minutes): it wakes, login page renders.
3. [ ] Register a new user with an email you control: the verification email arrives, the link verifies, a 100-cent signup credit shows.
4. [ ] Submit one cheap `[succeed]` generation as that user: status goes queued, processing, succeeded; the image shows (private bucket, signed URL); webhook deliveries show 200. Sleep the app (6 minutes) mid-generation once: the job still completes.
5. [ ] On Cloud, Commands tab: `php artisan reviewer:create --examples`. Save the printed password now; it is shown once.
6. [ ] Log in as the reviewer: admin, $10 minus held and charged amounts, four generations (`[succeed]`, `[fail]`, `[duplicate]`, `[slow]`) finished.
7. [ ] `[duplicate]`: history shows **one** charge; the Pixelforge dashboard shows two deliveries, the second answered 200 as a duplicate. `[fail]`: $0 charged.
8. [ ] Totals: Pixelforge `/v1/usage` for the prod key equals the in-app provider cost, nanodollar exact.

## 8. Submission

- [ ] Public GitHub repo URL, deployed app URL, Pixelforge account email, reviewer login. Leave the example generations in place; do not delete the app or rotate the prod key.

## If something fails

- Webhook 400: wrong secret or old clock; redeploy after fixing the secret, then use **Resend** in the Pixelforge dashboard.
- Jobs not running: Queues dashboard (not `queue:failed`); confirm `QUEUE_CONNECTION=cloud` and the queue is deployed.
- Images missing: bucket attached? disk name `generation_images`? never set public visibility on R2.
- "Too many connections": use the pooler host.
- Stuck generation: it self-repairs through catch-up on the next request, or fails at 1 hour with $0.
