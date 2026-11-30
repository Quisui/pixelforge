# Tasks: Generate and History UI

**Input**: [spec.md](spec.md), [plan.md](plan.md), [research.md](research.md), [data-model.md](data-model.md)
**Order**: TDD where testable (Pest for controllers, resources, job, `Generation::image()`, `Receipt`; vue-tsc for types). UI components have no JS runner: each UI task ends with `npm run build && npm run types:check` and a manual check named in the task. `[P]` = independent files. Run `DB_DATABASE=pixelforge_test_005 ./vendor/bin/pest <path>`; `composer quality-gate` at the end.
**Prerequisites**: 003 and 004 merged into this branch (generations table, applier, policy, `webhook_events` per the spec's timeline contract). Do not start code before that.

## Implementation status (2026-11-29)

Binding rulings supersede the historical task wording below. The shipped UI uses retro-warm modern components (`GenerationCard`, `EstimateCard`, `ReceiptCard`, `GenerationOptions`) instead of punch-card components. K5 combines announcements, reduced motion, and helpers in `useGenerationUi`. K2 uses one queued `StoreGenerationImage` listener with no separate job. K7 uses `GenerationImage::for()` and `ImageSource`; see `INTERVIEW.md`.

Completed backend tests cover own-row pagination, partial reloads, retry authorization, admin-only props, exact user-price receipts, image-source branches, idempotent image copying, and after-commit finalization. A new failing test exposed signed-URL leakage on interrupted reads; the listener now retries with a sanitized exception. Existing backend/tests were retained where compatible.

Browser checks cover both pages at 1280/360 px in both themes, keyboard submit and prompt expansion, one-visit focus/highlight, non-admin chip absence, estimate whitespace/debounce/stale responses/error recovery, polling page preservation and stop-on-final, initial-announcement silence, status changes, image reveal, and reduced-motion removal. Text contrast is at least 4.71:1 across measured semantic pairs; input boundaries are at least 3.40:1. Screenshot and gate evidence lives under `/private/tmp/005-current-*` and `/private/tmp/005-fixed-*`.

Timeline follow-up after 004: T014-T016 are complete. `WebhookEventResource` exposes only type, status label, source, delivery count, and first/last receipt timestamps. History eager-loads one ordered event query per nonempty page; `EventLog` remains array-prop driven. Pest covers every status, duplicate counts, poll source, and isolation for users and admins on both pages. A real browser pass confirms one duplicate row with “delivered 3 times”, “ignored (older)”, “recovered by polling”, and no overflow at 360 px. No webhook table or migration was created. Live Pixelforge and assistive-technology audio were not exercised; HTTP fixtures and DOM live-region checks were used. T040's commit instruction is superseded by the owner's no-commit instruction.

## Phase 0: Setup and approvals

- [x] T001 Create database `pixelforge_test_005`; confirm Pest runs with the env override. Check `Model::preventLazyLoading()` is on outside production (add to `AppServiceProvider` if missing, with a test that lazy loading throws).
- [x] T002 [P] Ask the owner for Vue Bits approval (spec Q3) and for answers to Q1 (receipt amounts) and Q4 (fonts). Record answers in spec "Open questions". T033 and T049-T050 are blocked on Q1 and Q3.

## Phase 1: Theme tokens (US9)

- [x] T003 [US9] Replace the neutral tokens in `resources/css/app.css` with the plan palette (light and dark), add a `--font-record` mono stack, a `.tabular` utility, and a `@media (prefers-reduced-motion: reduce)` block that removes decorative animation. Add the direction contract as the first body comment of `resources/views/app.blade.php`.
- [x] T004 [P] [US9] Create `resources/js/composables/usePrefersReducedMotion.ts` (`useMediaQuery`). Create `resources/js/types/generation.ts` (CaseFile, Receipt, EventRow, ImageSource, Estimate types matching the plan contract) and `resources/js/lib/generation.ts` (`hasNonFinal`, `statusTransitions`). Verify with `vue-tsc`.

## Phase 2: Image source and receipt (US4, US5) - backend core

- [x] T005 [US4] Test `tests/Unit/Generations/ReceiptTest.php`: worked example gives lines `$0.000575`, `$0.015300`, `$0.258000`, `$0.100000`, subtotal `$0.373875`, fee `$0.093469`, charged `$0.47`; lines sum to subtotal exactly; mismatch with stored charge returns null; missing usage or rates returns null; zero-token category prints `$0.000000`; marker: charge 36 of 36-47 gives 0, 47 gives 10000, 40 gives 3636, below range gives `below`, above gives `above`, min == max gives 10000, failed ($0) gives `below`.
- [x] T006 [US4] Create `app/Generations/Receipt.php` using 002 helpers (integers only). Make T005 green.
- [x] T007 [US5] Test `tests/Feature/Images/GenerationImageTest.php` (`Storage::fake`, time travel): stored copy present -> `stored` with a temporary URL; stored path set but file missing -> falls through to provider; unexpired provider URL -> `provider`; expired provider URL and no copy -> `expired`; failed/pending row -> `none`; two calls inside one 15-minute window return identical URLs, a call 16+ minutes later differs; also `retryInput()` returns exactly the four fields.
- [x] T008 [US5] Migration `add_image_path_to_generations_table`; `generation_images` disk and `generation_images_disk` key in `config/filesystems.php`; add `image()` and `retryInput()` to `Generation`; point 003's retry route to `retryInput()` if it duplicated the fields. Make T007 green.

## Phase 3: Image copy job (US5)

- [x] T009 [US5] Test `tests/Feature/Images/StoreGenerationImageTest.php` (`Http::fake`, `Storage::fake`): 200 PNG body stored at `generations/{uuid}.png` and `image_path` set; second run does nothing (no second HTTP call); non-PNG content type, wrong magic bytes, over 10 MB, 404, 410 store nothing and end without retry; 500 and connection error retry (job released); non-HTTPS URL never fetched; failed generation never fetched; log lines contain no query string of the URL.
- [x] T010 [US5] Create `app/Jobs/StoreGenerationImage.php` per plan. Make T009 green.
- [x] T011 [US5] Test `tests/Feature/Images/FinalizedWiringTest.php` (`Event::fake`, `Queue::fake`): applying a succeeded snapshot through the applier dispatches `GenerationFinalized` once after commit and the listener queues `StoreGenerationImage` once; failed snapshot dispatches the event but no job; applying the same snapshot twice queues once.
- [x] T012 [US5] Create `app/Events/GenerationFinalized.php`, `app/Listeners/QueueImageCopy.php`, one dispatch line in `GenerationStateApplier` (after commit, only when it became final), listener registration (auto-discovery). Make T011 green and re-run all 003 applier tests.

## Phase 4: Resource and History endpoint (US3, US6, US8 data)

- [x] T013 [US3] Test `tests/Feature/History/GenerationResourceTest.php`: exact key whitelist (assert no `user_id`, `pixelforge_id`, `rates`, `image_url`, `image_path`, `usage`); statuses give labels `queued` (pending), `queued`, `processing`, `succeeded`, `failed`, and `Confirming...` (submitting); charge null until final; failed shows charge 0 and error; succeeded includes receipt, marker, image.
- [x] T014 [P] [US6] Test `tests/Feature/History/WebhookEventResourceTest.php`: each of the four statuses maps to the right outcome words; `deliveries` 3 is kept; fields limited to the plan; works with 004's factory.
- [x] T015 [US3] Create `GenerationResource` and `WebhookEventResource`. Make T013-T014 green.
- [x] T016 [US3] Test `tests/Feature/History/HistoryPageTest.php` (`assertInertia`): guest redirected, unverified redirected; page `History` with only the user's generations newest first; 16 rows give 15 plus a next page link; admin sees only own rows; another user's generation, event and image URL absent from props; `highlight` present only right after a store redirect and gone on the next visit; exactly one query for events (no N+1; `preventLazyLoading` on); empty state props.
- [x] T017 [US3] Create `HistoryController`, route `history`, edit 003's `GenerationController@store` redirect (`route('history')` with flash `generation_id`; JSON 201 unchanged). Make T016 green and re-run 003 `StoreGenerationTest` (update the one assertion on the Inertia redirect target).
- [x] T018 [US8] Test partial reload: `X-Inertia-Partial-Data: generations` returns only that prop; a final-only page returns the same props (polling off is a client decision).

## Phase 5: Generate endpoint (US1, US2)

- [x] T019 [US1] Test `tests/Feature/Generate/GeneratePageTest.php`: guest redirected; page `Generate` with defaults; `isAdmin` and `simulateKeywords` (six keywords) only for admin, empty array and false for a normal user; `inFlightCount` counts pending, submitting, queued, processing for the user only; `?retry={uuid}` prefill for the owner and an admin, 403 for another user, 404 unknown, and the response contains only the four fields.
- [x] T020 [US1] Create `GenerateController`, route `generate`. Make T019 green.
- [x] T021 [US2] Test (same file): a normal user with two in-flight rows still gets the page (the server limit is enforced by 003); posting a third returns 422 with 003's message (regression).

## Phase 6: Generate page (US1, US2, US9)

- [x] T022 [US1] Create `composables/useEstimate.ts` (debounce 400 ms, abort, ignore stale, untrimmed prompt, error state). Write the pure ordering rule so a late old response cannot win; check with a throwaway script in the scratchpad (not committed) and vue-tsc.
- [x] T023 [P] [US1] Components `PromptField`, `OptionColumns` (size and quality as real radio groups styled as punched columns, `fieldset` + `legend`), `ReferenceUrls` (add up to 4, remove, blank rows dropped, "n of 4").
- [x] T024 [P] [US1] Components `EstimateTape` (idle, loading, range, unavailable messages; `aria-live` NOT used here to avoid chatter; range text static) and `SimulateChips` (rendered with `v-if="isAdmin"`, buttons append keyword once).
- [x] T025 [US2] `pages/Generate.vue`: Inertia `useForm`, in-flight notice with `aria-describedby` on Submit, disabled while processing or at 2 in flight, first-error focus, prefill note, 422 message under Submit. Add sidebar entries "Generate" and "History" and make the post-login landing Generate (FR-018). Manual: keyboard-only submit; non-admin DOM has no chips (inspect); 360 px layout.

## Phase 7: History page (US3-US8)

- [x] T026 [P] [US3] `LocalTime.vue` (`<time datetime title>` local format + sr-only UTC) and `StatusLabel.vue` + `Stamp.vue` (`Confirming...` + UNCONFIRMED stamp with explanation line; stamp text, not colour alone; distinct border style per status).
- [x] T027 [P] [US5] `GenerationImage.vue`: stored/provider image with alt text, expired and none placeholders, `onerror` fallback ("Image could not be loaded."), `loading="lazy"`; no reveal accent yet.
- [x] T028 [P] [US4] `RangeScale.vue`: scale min to max, marker at `basis_points`, sentence verdict, text alternative "Charged $0.47, within the estimate $0.36 - $0.47"; static (no transitions).
- [x] T029 [P] [US6] `EventLog.vue`: rows with local time, type, outcome words, "delivered N times", empty text, "Show all" after 20 (`Collapsible`, keyboard operable).
- [x] T030 [US3] `CaseFile.vue`: assemble sections, prompt clamp with expand button, error block (code, message, "Not charged"), Retry link `/generate?retry={id}` for final rows, `aria-current` + "New" stamp when `highlight` matches.
- [x] T031 [US8] `composables/useGenerationPolling.ts` and `useStatusAnnouncer.ts`; `pages/History.vue` with drawer, pagination links ("Older", "Newer"), empty state, connection-lost text, hidden `aria-live="polite" role="status"` region. Manual: submit with `[slow]`, watch status change announce once (screen reader or the DOM region), polling stops when final (Network tab).
- [x] T032 [US8] Manual keyboard pass over History (tab order, focus ring, expand, event log, Retry, pagination).
- [x] T033 [US4] `ReceiptTape.vue` per Open question 1 (default: lines, subtotal, 25% fee, rounding, charged; fallback text "Itemised receipt unavailable."). Blocked on owner answer to Q1.

## Phase 8: Motion accents (US9) - blocked on owner approval (T002)

- [x] T034 [US9] After approval, copy in Vue Bits components via the shadcn registry into `resources/js/components/vuebits/` (`ScanlineShimmer`, `ImageReveal` or the two the owner picks); no npm package, no `package.json` change (check the diff).
- [x] T035 [US9] Wire shimmer into `CaseFile` for `processing` and image reveal into `GenerationImage` when the stored image first appears, both `v-if="!reduced"`; costs and status text are siblings, never inside animated elements. Manual: toggle reduced motion in OS or devtools, confirm neither mounts and nothing else moves.

## Phase 9: Polish, review, docs

- [x] T036 [US9] Contrast check of every text/background pair in both themes against AA (measure, adjust tokens in `app.css`); record the table in the PR notes, not a new doc.
- [x] T037 [US9] Screenshots light and dark at 1280 and 360 px for Generate, History (processing, succeeded, failed, Confirming...), kept in the scratchpad for the README task later.
- [x] T038 `composer quality-gate` (Pest, Pint, Larastan, vue-tsc). Add `// ponytail:` free comments only where a known ceiling exists (PNG check, poll interval).
- [x] T039 Run the impeccable finish review (`impeccable-finish-reviewer`) against `.impeccable/direction-contract.md` and the screenshots; fix the ordered material findings.
- [x] T040 Run `impeccable-documenter` to write `DESIGN.md` from the shipped UI; commit as `docs(design): record 005 design system`.
- [x] T041 Review checklist: no new package, no float money, chips absent from non-admin DOM, no provider URL or `image_path` in any prop, no Loki/TVA/Miss Minutes references (`grep -ri "loki\|tva\|miss minutes"`), 003 tests still green.

## Coverage

US1: T019-T025. US2: T017, T021, T025. US3: T013, T015-T017, T026, T030. US4: T005-T006, T028, T033. US5: T007-T012, T027, T035. US6: T014, T029. US7: T020, T030. US8: T018, T031-T032. US9: T003-T004, T034-T037. FR-001..FR-020 each map to at least one task; FR-020 is checked in T041.
