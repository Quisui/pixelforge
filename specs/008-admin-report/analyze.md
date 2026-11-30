# Analysis Report: 008-admin-report

**Scope**: spec.md, plan.md, research.md, data-model.md, tasks.md vs constitution v1.0.0, the 003 `generations` schema, the 006 admin gate, and the `/v1/usage` documentation. Read-only analysis; MEDIUM findings were fixed in the documents afterwards (marked).

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | MEDIUM | `/v1/usage` scope vs report scope | `/v1/usage` covers only the calling key; the report covers every user, which is the same key here. Generations made by hand with the key show as a mismatch. | Accepted and written in spec Edge Cases and Assumptions; the cross-check is meant to surface this. |
| A2 | MEDIUM | `Nanodollars::parseRate` | Allows 3 decimals; `cost_usd` has 9. Reusing it would reject or misread valid values. | Fixed: new `parseUsd` and tests T002. |
| A3 | MEDIUM | `formatNano` and negatives | `formatNano` breaks on negative input; the difference can be negative. | Fixed: `formatSigned` (T002-T003). |
| A4 | MEDIUM | Failed rows with nonzero `provider_cost_nano` | The 003 check only requires NOT NULL; a failed row could carry a cost. Counting them would break "failed = 0" and the Pixelforge match (failed is never billed). | Fixed: filter `status = succeeded` everywhere; T006(c) tests a failed row with a nonzero cost. |
| A5 | MEDIUM | Chunking vs 92-day cap | The report never exceeds 92 days, so chunking is unreachable from the page. | Accepted (owner decision), unit-tested in T004, noted in research and spec Assumptions. Delete if the owner reconsiders. |
| A6 | MEDIUM | Server time zone | Grouping by `completed_at::date` would use the session zone. | Fixed: explicit `AT TIME ZONE 'UTC'`; T006(b) sets a non-UTC app and DB session zone. |
| A7 | MEDIUM | Where numbers are formatted | Formatting in JS risks `toFixed` or float parsing of nano values above 2^53. | Fixed: PHP pre-formats `*_label` strings; Vue only renders (T013, T024 grep). |
| A8 | LOW | Audit trail (constitution VI) | Read-only page moves no money or state. | No audit record; stated in plan Constitution Check. |
| A9 | LOW | Per-user table size | No pagination. | Open question 3; revisit if user count grows. |
| A10 | LOW | Cache staleness | Up to 5 minutes of lag can show a transient difference. | UI note (T020) and spec Edge Cases. |
| A11 | LOW | `is_admin` in the shared prop | Already serialized; the 006 allow-list test may need a one-line update. | T018-T019 cover both outcomes. |
| A12 | LOW | HUD dependency | The page is styled with the HUD branch, which is not on `main` yet. | PHP tasks do not depend on it; T026 re-checks after merge. |
| A13 | LOW | CSV injection | Names are user-controlled. | FR-015 and T016. |

## Coverage

- Requirements to tasks: FR-001..FR-018 all mapped (see tasks "Coverage"); 18/18. FR-018 (negative scope) is checked by T025 and by the absence of files.
- User stories 1..4 each have test tasks before implementation tasks (T002 before T003; T004 before T005; T006-T008 before T009; T010-T011 before T012; T013-T014 before T015; T016 before T017; T018 before T019; the Vue page T020 follows the page-data tests, with manual check T023).
- Success criteria: SC-001 T006-T007; SC-002 T006; SC-003 T007, T013; SC-004 T011; SC-005 T010, T013, T018; SC-006 T014; SC-007 T026.
- Brief checklist: admin-only with 403 test, default 7 days and 92 max, daily table with all columns and match or exact difference, per-user table with Deleted user, totals rows, integer money, UTC grouping, client `usage()` with Http::fake, chunking, 5-minute cache, "unavailable" degradation, streamed CSV without a package, one report class, tests for sums, midnight boundary, mismatch, 92-day validation, admin-only and CSV, test DB `pixelforge_test_008`, admin-only sidebar link. All present.
- Constitution: no violations. No orphan tasks; no conflicting requirements.

## Counts

CRITICAL 0 | HIGH 0 | MEDIUM 7 (5 fixed, 2 accepted: A1, A5) | LOW 6
