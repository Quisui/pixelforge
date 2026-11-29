# Analysis Report: 007-deploy-reviewer

**Scope**: spec.md, plan.md, research.md, tasks.md, docs/deploy.md vs constitution v1.0.0 and specs 003-006 (docs). Read-only; fixes marked.

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | HIGH | spec FR-009, constitution V | Cloud needs two Composer packages; "no new package without approval". | Open question 1, task T001 blocks T003. |
| A2 | HIGH | spec Open question 2 | Resend free needs a verified domain to mail strangers; without it, grader registration emails fail. | Brevo fallback; reviewer is pre-verified so grading never depends on mail. Owner decides. |
| A3 | MEDIUM | tasks T009 | Max-2-in-flight with 4 keywords: wait loop depends on 003's in-flight query and queue finishing. Under hibernation workers run, so it works, but slow runs take time. | Bounded `--timeout`, re-run safe (US2.3, FR-007). |
| A4 | MEDIUM | plan, 005 | Cloud writes the bucket disk config itself; 005 reads `GENERATION_IMAGES_DISK`. Names must match. | Disk name `generation_images` fixed in plan and deploy.md; check at T002. |
| A5 | MEDIUM | spec Assumptions | Env names `PIXELFORGE_API_KEY` assumed; only `PIXELFORGE_WEBHOOK_SECRET` appears in 004. | T002 confirms; T011 re-checks deploy.md. |
| A6 | LOW | plan | Cheapest size and quality helper depends on 002 enums. | Confirm at implementation; tiny helper only if missing. |
| A7 | LOW | deploy.md | Trusted proxies `*` is acceptable only because origin is behind Cloud's LB. | Stated in research; smoke test 2 and T004. |
| A8 | LOW | spec FR-004 | Test "no direct insert" is indirect. | T009 asserts idempotency header and hold row exist. |

## Coverage

- FR-001..003 T006-T008; FR-004..007 T009-T010; FR-008 T004-T005; FR-009 T003; FR-010 T011-T012; FR-011 phase 5 all `[owner]`; FR-012 T003. 12/12 covered.
- US1 T007-T008, US2 T009-T010, US3 T004-T005 and phase 5, US4 T012. Tests precede implementation in every code pair.
- SC-001 T007/T009; SC-002 T004; SC-003 T014; SC-004 T024-T026; SC-005 T013.
- Constitution: no violations pending A1 approval. No orphan tasks. Spec 004 hibernation rationale (no cron) is consistent; spec 006 reviewer top-up key `reviewer` matches.

## Counts

CRITICAL 0 | HIGH 2 (owner decisions) | MEDIUM 3 | LOW 3
