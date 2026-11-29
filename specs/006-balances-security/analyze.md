# Analysis Report: 006-balances-security

**Scope**: spec.md, plan.md, research.md, data-model.md, tasks.md vs constitution v1.0.0, 003 plan and data model, and the 003 skeptic answers (S1 to S9). Read-only analysis; MEDIUM findings were fixed in the documents afterwards (marked).

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | MEDIUM | 003 plan vs S7 | 003 plan still lists `GenerationFinalized` and a `transition()` without a return value; S7 moves the event to 006 and makes `transition()` return bool. | Fixed: spec Assumptions and FR-009, T020 edit the applier and add the event with its listener; 003 applier tests re-run unchanged. |
| A2 | MEDIUM | FR-010 vs crash window | A listener alone leaves a hold forever if the process dies after commit. | Fixed: FR-011 and T021 add `credits:settle-missing`, reused by 004 catch-up. |
| A3 | MEDIUM | 003 `retry` and ledger | Retry creates a new generation: must also hold. | Covered by T013 (second generation, own hold). |
| A4 | MEDIUM | Hold vs actual rates | Estimate uses the current pricing table while Pixelforge freezes rates at creation; actual may exceed max. | Accepted: exact charge, negative balance allowed and logged (spec Edge Cases, Open question 3). |
| A5 | MEDIUM | CSP vs inline blade | `app.blade.php` has an inline script and style that a strict CSP would block. | Fixed: FR-016, T029-T031 (nonce on both). |
| A6 | LOW | Password change vs 001 TODO | Memory note said change should call `revokeCredentials()`; later hardening reversed wiping second factors on reset. | Resolved as sessions only (US8, Open question 2). |
| A7 | LOW | `style-src 'unsafe-inline'` | Weakens CSP slightly. | Accepted and written in SECURITY.md known limits. |
| A8 | LOW | Reviewer top-up | 007 owns the command; 006 only guarantees the ledger API and key. | Out of scope noted; T008 proves the key rule. |
| A9 | LOW | Fake payments | "Buy credits" has no payment security surface. | Stated in spec Assumptions and SECURITY.md. |
| A10 | LOW | Partial unique index with `insertOrIgnore` | `ON CONFLICT DO NOTHING` without a target works for partial indexes; verified by T004 and T009 on real Postgres. | Test-covered. |

## Coverage

- Requirements to tasks: FR-001..FR-021 all mapped (see tasks "Coverage"); 21/21. FR-021 (negative scope) is checked by T040 and by the absence of files.
- User stories 1..9 each have test tasks before implementation tasks (T004-T005 before T006; T008-T009 before T010; T011 before T012; T013-T016 before T017; T018-T019 before T020; T021 test and command in one task, test first; T022 before T023; T024 before T025; T026-T027 before T028; T029 before T030; T034 before T035; T036 before T037).
- Success criteria: SC-001 T009, T018; SC-002 T009, T021; SC-003 T022; SC-004 T016; SC-005 T029, T031; SC-006 T034; SC-007 T041.
- Brief checklist: ledger kinds, unique index, $1 and $10 top-ups, packs, idempotent purchase, hold under user lock in the submit transaction, available = sum, block with message and link, settle via listener, credits backend; policies, admin gate, secrets, throttles, headers, cookies, audits, password-change revocation, second-factor research, SECURITY.md with accepted risks. All present.
- Constitution: no violations. No orphan tasks; no conflicting requirements.

## Counts

CRITICAL 0 | HIGH 0 | MEDIUM 5 (4 fixed, 1 accepted) | LOW 5
