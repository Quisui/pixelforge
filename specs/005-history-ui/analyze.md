# Analysis Report: 005-history-ui

**Scope**: spec.md, plan.md, research.md, data-model.md, tasks.md vs constitution v1.0.0, 003 plan/data-model/skeptic answers, and 004's planned `webhook_events` (docs in progress). Read-only; fixes noted.

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | HIGH | spec FR-011 vs 003 skeptic S7 | 003 cut `GenerationFinalized`; 005 needs a post-commit hook for the image copy. | 005 adds the event and one dispatch line in the applier (T011-T012), re-running 003 applier tests. Merge order 005 before 006. Open question 2. |
| A2 | MEDIUM | spec US4 vs PRODUCT.md | Per-line receipt amounts expose provider-rate cost, which PRODUCT.md places in the admin report. | Open question 1; T033 blocked until the owner decides; fallback text covers missing data. |
| A3 | MEDIUM | 004 dependency | Timeline column names are from a spec still being written. | Contract kept to 7 columns and one relation; only `WebhookEventResource` knows the names (T014). Listed under Dependencies. |
| A4 | MEDIUM | US5.7 | Signed URL changes each call, which would reload the image on every poll. | Rounded expiry (plan, T007 asserts stability). |
| A5 | MEDIUM | 003 `GenerationController@store` | 003 specified "redirect back"; 005 changes it to History, touching a 003 test. | T017 edits the redirect and the one assertion; called out in the task. |
| A6 | MEDIUM | No JS runner | Client logic (debounce, stale responses, announcer) is untested by automation. | Logic kept in typed pure functions; manual checks named per task; Vitest left as an owner decision (Out of Scope, research). |
| A7 | LOW | Vue Bits | New code needing approval blocks T034-T035 only. | Pages ship without accents; tasks isolated in Phase 8. |
| A8 | LOW | Palette | Values are a first pass, contrast unverified. | T036 measures and adjusts; spec requires AA. |
| A9 | LOW | Image SSRF | Provider URL host not allow-listed. | HTTPS only, size and type bounds; Open question 6. |
| A10 | LOW | History scope | Admin sees only own rows; could surprise a reviewer. | Stated in US3.6; all-users view is 008. |

## Coverage

- Requirements to tasks: FR-001..FR-020 covered (see tasks "Coverage"); 20/20.
- Each story has a test or named manual check before or with its implementation: US1 T019 before T020; US4 T005 before T006; US5 T007 before T008, T009 before T010, T011 before T012; US3 T013-T016 before T015/T017; UI tasks have manual checks.
- Success criteria: SC-001 T017/T025; SC-002 T005; SC-003 T016; SC-004 T007-T010; SC-005 T018/T031; SC-006 T035; SC-007 T036-T037; SC-008 T038-T040.
- Constitution I (no floats, stored charge wins), V (no package, one image method), VI (policy, whitelist), VII (labels, aria-live, reduced motion, themes), VIII (T041 grep): no violations.
- Brief items checked: prompt/size/quality/4 refs, debounced estimate, admin-only chips, max-2 message, redirect with highlight, plain labels + `Confirming...` stamp, estimate vs actual, receipt + marker, timeline, signed image, expired placeholder, error code + message, Retry prefill, 3 s `usePoll` only while non-final, local time with UTC, private-disk copy job, single image method, aria-live, keyboard, reduced motion, light/dark, impeccable finish and `DESIGN.md`.

## Counts

CRITICAL 0 | HIGH 1 (resolved in design) | MEDIUM 5 (1 open owner question, rest handled) | LOW 4
