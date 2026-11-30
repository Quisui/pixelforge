# Analysis Report: 004-webhooks

**Scope**: spec.md, plan.md, research.md, data-model.md, tasks.md vs constitution v1.0.0, the 003-generate plan and its skeptic overrides (applier returns bool, forward-only `rank >`, no `metadata` column, no `GenerationFinalized`, client builds `metadata.local_id`). Read-only analysis; MEDIUM findings were fixed in the documents afterwards where marked.

## Findings

| ID | Severity | Where | Finding | Resolution |
|---|---|---|---|---|
| A1 | MEDIUM | owner scope vs data-model | Owner listed `duplicate` as a status, but one row per `event_id` plus a unique index cannot hold a second row; a `duplicate` status on the first row would overwrite its real outcome. | Fixed: `deliveries` count and `isDuplicated()` replace the status; recorded as Open question 1. |
| A2 | MEDIUM | 003 spec US4.5 / plan "adds nothing new" vs skeptic S4 | 003's text says a late equal-rank snapshot fills `pixelforge_id` and rates; S4 removed that branch. 004 must not rely on it. | Fixed: 004 resolves by `metadata.local_id`, applies webhook-first snapshots (which carry id and rates) and lets the late POST snapshot be ignored (spec US3.6, T012). |
| A3 | MEDIUM | plan, PixelforgeClient | `find()` is added to a file 003 creates in parallel; merge conflict or missing exception types. | Accepted with mitigation: additive method, tasks prerequisite says 003 merged first, T018 tests it. |
| A4 | MEDIUM | spec FR-012 | Catch-up queues a job from a middleware on every authenticated request (one cache write per request). | Accepted: `Cache::add` is one indexed write; errors swallowed (T019); only the first request per minute dispatches. |
| A5 | LOW | spec Event outcome | `received` is a status not in the owner's list. | Documented as Open question 2. |
| A6 | LOW | constitution VI | A route throttle keyed by IP may collide behind Laravel Cloud proxies. | Open question 5; limiter is generous (300 per minute). |
| A7 | LOW | data-model `payload` | Stores prompts and signed image URLs indefinitely. | Open question 4; no secrets inside, owner-visible data only. |
| A8 | LOW | plan apply flow | Lock order event then generation; a future code path locking generation then event would deadlock. | Noted in plan; only this job touches both. |
| A9 | LOW | tasks T010 | A true two-connection race test is hard under Pest transactions. | Task allows `insertOrIgnore` returning 0 on the second call plus a second connection if available; the unique index is the real guarantee (T005). |

## Coverage

- Requirements to tasks: FR-001..FR-017 all mapped (see tasks "Coverage"); 17/17 covered. FR-017 (negative scope) is checked by T024 and by the absence of files.
- User stories 1..6 each have test tasks before implementation tasks (T003 before T004; T005 before T006; T009-T010 before T011; T012-T015 before T016; T018-T020 before T021).
- Owner-required tests: signed fakes (T008-T009), duplicate (T010, T017), out-of-order (T013), webhook before POST response (T012), bad signature (T009), stale timestamp (T009), ping (T009), unknown generation (T015), catch-up throttle (T019). 9/9 present.
- Constitution: II, III, IV, V, VI satisfied; I untouched (money only in the applier). No orphan tasks, no conflicting requirements after A1 and A2.

## Counts

CRITICAL 0 | HIGH 0 | MEDIUM 4 (2 fixed, 2 accepted) | LOW 5
