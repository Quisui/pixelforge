# Analysis Report: 002-money

**Scope**: spec.md, plan.md, research.md, data-model.md, tasks.md vs constitution v1.0.0. Read-only analysis; medium findings were fixed in the spec afterwards (marked).

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | MEDIUM | spec US4.2 vs plan contract | Spec said "redirected or refused"; plan says 401 for JSON. Ambiguous test target. | Fixed: spec now says 401 for JSON requests. |
| A2 | MEDIUM | spec US3.2, FR-005 | "Characters" not defined; `mb_strlen` counts code points, which differs from user-perceived characters for ZWJ emoji. | Fixed: spec states characters = Unicode code points (`mb_strlen`), matching Pixelforge's documented rule. |
| A3 | LOW | spec SC-002 | "zero floats" is only checkable by inspection. | Covered by task T021 (grep self-check). |
| A4 | LOW | constitution I | "Charge recorded exactly once via DB constraint" is not exercised here (no tables). | Plan Constitution Check marks it as 006; no action. |
| A5 | LOW | plan structure | Exception classes appear only in parentheses. | Named in T014; no action. |

## Coverage

- Requirements to tasks: FR-001 T021; FR-002 T003-T004; FR-003 T007-T008; FR-004 T009-T010; FR-005/006/007 T015-T016; FR-008 T017-T018; FR-009 T001-T002, T019-T020; FR-010 T019-T020; FR-011 T011-T012; FR-012 enforced by plan (no tables or packages). 12/12 covered.
- User stories 1-6 each have a test task before the implementation task.
- Success criteria: SC-001 T015/T019; SC-002 T021; SC-003 T009; SC-004 T017; SC-005 T022.
- Constitution: no violations. No orphan tasks. No duplicated or conflicting requirements. Worked-example numbers re-derived by hand: max 575+15,300+258,000+100,000 = 373,875 token-units x 1,000 = 373,875,000 nano; x 1.25 = 467,343,750 -> 47 cents; min 425+15,300+258,000+12,500 = 286,225 -> 357,781,250 -> 36 cents.

## Counts

CRITICAL 0 | HIGH 0 | MEDIUM 2 (fixed) | LOW 3
