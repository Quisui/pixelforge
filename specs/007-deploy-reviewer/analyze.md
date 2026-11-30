# Analysis Report: 007-deploy-reviewer

**Run**: 2026-11-30, after aligning with ADR 0001 and the owner decisions.
**Scope**: spec.md, plan.md, research.md, tasks.md, docs/deploy.md vs constitution v1.0.0, ADR 0001, specs 003-006 and main's code. Read-only; fixes marked.

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| B1 | HIGH | spec FR-002, 006 | `CreditLedger::topup` exists only in the unmerged 006 branch (`topup(User, int, string): bool`, key `reviewer`, 1,000 cents). | T002 blocks T006 until 006 is on main; names re-checked then. |
| B2 | MEDIUM | spec Open Q2, deploy.md | `config/filesystems.php` already defines a local `generation_images` disk; a Cloud bucket with the same name may be shadowed or may arrive under another name. | Smoke test 4 verifies; fallback is setting `GENERATION_IMAGES_DISK` (no code). |
| B3 | MEDIUM | spec FR-008 | Cloud documents no trusted-proxy page or inbound IP range; `*` rests on its network page quote ("the public can reach them only through the Cloud Edge Network"). | Quote kept in spec, research, deploy.md; T004 tests both `*` and empty. |
| B4 | MEDIUM | tasks T009, 003 | `CreateGeneration` throws a validation error at 2 in flight; the command must pre-check `inFlight()` and wait, not catch. | Encoded in spec US2.2 and plan design. |
| B5 | LOW | plan | `Size`/`Quality` have no `cheapest`; plan uses `Size::Square`, `Quality::Low`. | T002 confirms against pricing table. |
| B6 | LOW | plan | Insufficient-credits and pricing-unavailable exception class names are not confirmed (006 unmerged). | T002. |
| B7 | LOW | research | Cloud edge WAF can block default-User-Agent callbacks; only a risk note. | In deploy.md failure list. |

Closed since the last run: mail provider (A2), package approval (A1), env-name drift (A5: `PIXELFORGE_API_KEY`, `PIXELFORGE_WEBHOOK_SECRET`, `PIXELFORGE_BASE_URL` confirmed in `config/services.php`), disk name (A4 confirmed), proxy middleware (already on main, no code task).

## Coverage

- FR-001..003 T006-T008; FR-004..007 T009-T010; FR-008 T004-T005 plus deploy env; FR-009 T003; FR-010 T011-T012; FR-011 phase 5 all `[owner]`; FR-012 T003; FR-013 plan (no scheduler). 13/13 covered.
- US1 T007-T008, US2 T009-T010, US3 T004-T005 and phase 5, US4 T012. Tests precede implementation in every code pair.
- SC-001 T007/T009; SC-002 T004; SC-003 T014; SC-004 T024-T026; SC-005 T013.
- Constitution: no violations. ADR 0001: no mail, verification, 2FA or passkey step remains (grep clean except the "no mail" statements). Webhook URL `/webhooks/pixelforge` matches `routes/webhooks.php`.

## Counts

CRITICAL 0 | HIGH 1 | MEDIUM 3 | LOW 3
