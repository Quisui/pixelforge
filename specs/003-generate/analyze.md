# Analysis Report: 003-generate

**Scope**: spec.md, plan.md, research.md, data-model.md, tasks.md vs constitution v1.0.0 and the 002-money plan with its round-2 changes. Read-only analysis; MEDIUM findings were fixed in the documents afterwards (marked).

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | MEDIUM | spec FR-005 vs 002 plan | Disabling trimming for `prompt` also changes `/estimate` (002) and makes `required` accept whitespace-only prompts. | Fixed: T017 covers both endpoints and adds `regex:/\S/` to the shared rules; research records the risk. |
| A2 | MEDIUM | spec status list vs constitution VII | Two extra local statuses (`pending`, `submitting`) could break "labels are exactly four". | Fixed: spec "Local status" defines display labels (`queued`, `Confirming...`); T002 tests `label()`. |
| A3 | MEDIUM | FR-002 final-row CHECK vs applier | A CHECK requiring cost and charge on final rows means a bug in the applier fails loudly at the DB; the factory must also satisfy it. | Fixed: T007 requires consistent factory final states; T006 tests the CHECKs. |
| A4 | MEDIUM | 002 names | 003 depends on `Charge`, `Estimator::estimate(table, ...)`, `PricingSource::get()` as described in round-2 notes, not yet in code. | Accepted risk, stated in spec Assumptions and tasks prerequisite; only call sites change if names differ. |
| A5 | LOW | spec US4.5 vs T013 | Late-POST "fills missing fields" rule is subtle. | Covered by an explicit test (T013) and the plan's applier pseudocode. |
| A6 | LOW | constitution I | "Charge recorded exactly once via DB constraint" is only a per-row guarantee here. | Plan Constitution Check assigns the unique ledger constraint to 006. |
| A7 | LOW | spec FR-009 constants | Cap 8 and 300 s ceiling are our choices, not API rules. | Listed under Open questions. |
| A8 | LOW | spec FR-014 | An event with zero listeners looks speculative. | Kept deliberately as the 005/006 seam (one class, named in plan); no abstraction beyond it. |
| A9 | LOW | tasks T016 | A true parallel-lock test is hard in Pest on one connection. | Task allows a stale-model simulation; the lock itself is `lockForUpdate` in one place. |

## Coverage

- Requirements to tasks: FR-001..FR-020 all mapped (see tasks "Coverage"); 20/20 covered. FR-020 (negative scope) is checked in review T034 and by the absence of files.
- User stories 1..7 each have test tasks before their implementation tasks (T017-T020 before T021; T022 before T023; T024-T028 before T029; T030 before T031; T011-T014 before T015).
- Success criteria: SC-001 T011; SC-002 T013; SC-003 T024-T025, T027; SC-004 T026; SC-005 T006, T014, T024; SC-006 T035.
- Every Pixelforge error code in the brief (400, 401, 409, 422, 429 x3, 503) has a task; keyword behaviors `[blocked]` and `[overloaded]` are in T024 and T025.
- 001 FR-007 carried: T006 (FK refuses delete) and T008 (anonymize keeps rows).
- Constitution: no violations. No orphan tasks, no duplicated or conflicting requirements.

## Counts

CRITICAL 0 | HIGH 0 | MEDIUM 4 (3 fixed, 1 accepted) | LOW 5
