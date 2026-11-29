# Tasks: Deploy and Reviewer

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md)
**Order**: TDD for code. `[owner]` = Carlos clicks or runs it; agents never do these. `[P]` = independent files. Run `./vendor/bin/pest <path>`; `composer quality-gate` at the end.

## Phase 0: Decisions (blocking)

- [ ] T001 [owner] Answer the Open questions in spec.md (packages, mail provider and domain, reviewer email, region).
- [ ] T002 Wait for 003 to 006 to be merged into main; confirm `CreateGeneration`, `CreditLedger::topup`, env names, 005 disk config key; adjust plan names if they differ.

## Phase 1: Packages and proxies (US3)

- [ ] T003 [US3] After approval: `composer require aws/aws-sdk-php league/flysystem-aws-s3-v3`; check `composer quality-gate` still green and no change to local/CI behaviour (FR-012).
- [ ] T004 [US3] Test `tests/Feature/TrustedProxiesTest.php`: request with `X-Forwarded-Proto: https`, `X-Forwarded-For: 203.0.113.9` from a non-local remote address reports `secure()` true and `ip()` 203.0.113.9.
- [ ] T005 [US3] Add `trustProxies(at: '*')` in `bootstrap/app.php`.

## Phase 2: Reviewer account (US1)

- [ ] T006 [US1] Create `config/reviewer.php` (email, password from env).
- [ ] T007 [US1] Test `tests/Feature/Reviewer/CreateReviewerTest.php` (write red first): create with generated password (admin, verified, 1,000-cent topup key `reviewer`, password printed once and `Hash::check` passes); env password used and not printed; re-run no second topup and password unchanged; `--reset-password` changes it; existing normal user refused without `--force`; invalid and anonymized email refused; short env password refused; email from config when option absent; no email at all fails.
- [ ] T008 [US1] Create `app/Reviewer/ReviewerAccount.php` and `app/Console/Commands/CreateReviewer.php` (no `--examples` yet).

## Phase 3: Example runs (US2)

- [ ] T009 [US2] Test `tests/Feature/Reviewer/ExampleRunsTest.php` (red first): `Http::fake` Pixelforge, sync queue; four generations with the four keywords via `CreateGeneration` (spy that no `Generation::create` is called directly: assert the Idempotency-Key header and hold ledger row exist); cheapest size and quality; two in flight then `Sleep::fake` advances and the rest are submitted; timeout leaves `missing` and exit code 1; re-run submits nothing; skip keyword with existing generation; `InsufficientCredits` reported; no generation without `--examples`.
- [ ] T010 [US2] Create `app/Reviewer/ExampleRuns.php`; wire `--examples` and `--timeout` in the command; print a table of keyword, status, uuid.

## Phase 4: Docs (US3, US4)

- [ ] T011 [P] [US3] Review `docs/deploy.md` (written with this spec) against the final env names after T002; fix drift.
- [ ] T012 [P] [US4] Create `README.md` skeleton with the plan's section headings and TODO markers for the owner's text.
- [ ] T013 [US3] `git grep -n -i -E "(secret|password|api_key)\s*=\s*[A-Za-z0-9]{12,}"` and `.env.example` review: only placeholders (SC-005). Add the new env names to `.env.example` with empty values.
- [ ] T014 Run `composer quality-gate`; then `/shipgate 007-deploy-reviewer`. Commit as Quisui, no push.

## Phase 5: Deploy (all `[owner]`, follow docs/deploy.md; agents do not run these)

- [ ] T020 [owner] Push the repo: `gh repo create Quisui/pixelforge --public --source ~/Herd/pixelforge --push` after the owner OKs.
- [ ] T021 [owner] Create the Pixelforge prod API key; note its webhook secret.
- [ ] T022 [owner] Cloud: app from GitHub, region, hibernation, database, bucket, managed queue, env vars; first deploy.
- [ ] T023 [owner] Set the webhook URL in the Pixelforge dashboard; copy the secret into Cloud env; redeploy.
- [ ] T024 [owner] Run smoke tests 1 to 4 from docs/deploy.md.
- [ ] T025 [owner] Run `php artisan reviewer:create --examples` via the Cloud Commands tab; save the printed password.
- [ ] T026 [owner] Smoke tests 5 to 8: usage matches, `[duplicate]` one charge, registration email verifies, hibernation wake.
- [ ] T027 [owner] Fill the submission: repo URL, app URL, Pixelforge email; add reviewer login to the note.

## Dependencies

T001, T002 first. T004 before T005. T007 before T008. T009 before T010. Phase 5 only after T014.
