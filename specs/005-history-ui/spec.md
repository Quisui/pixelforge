# Feature Specification: Generate and History UI

**Feature Branch**: `005-history-ui`

**Created**: 2026-11-29

**Status**: Draft

**Input**: User description: "The two Inertia Vue pages: Generate (prompt, size, quality, up to 4 reference URLs, live estimate range, admin-only Simulate chips, in-flight message) and History (case-file cards with status, estimate versus actual charge, receipt breakdown, webhook event timeline, private image, error, Retry, 3 s polling). Plus the queued job that copies the finished image to a private disk. Original 1970s Punch-Card Records Office theme, light and dark, accessible."

## Glossary

(Terms from 001-003 apply: Generation, Estimate, Charge, Provider cost, Frozen rates, Snapshot, Applier, Confirming, In flight.)

- **Case file**: one History card for one generation.
- **Receipt**: the itemised cost block of a succeeded case file (adding-machine tape style).
- **Marker**: a tick on the estimate range scale showing where the actual charge landed.
- **Timeline**: the list of webhook events received for one generation, one row per event id.
- **Stored copy**: the PNG copied to the app's private disk after success.
- **Final**: status `succeeded` or `failed`.
- **Accent**: one of the two decorative Vue Bits effects (scanline shimmer, image reveal).

## Dependencies (this spec does not build them)

| From | What 005 relies on |
|---|---|
| 001 | Auth, verified users, `auth.user.is_admin` shared prop, theme tokens in `app.css`, `AppLayout`, shadcn-vue components, light/dark switch. |
| 002 | `POST /estimate` returning `{min,max}` each with `provider`, `charge_cents`, `charge`; `Rates`, `TokenUsage`, `Nanodollars`, `Charge` helpers; `Size`/`Quality` enums. |
| 003 | `generations` table and `Generation` model, `GenerationStatus` (`label()`, `isFinal()`, `isInFlight()`), `GenerationStateApplier` (returns whether a row became final), `GenerationPolicy::view`, `POST /generations`, `GET /generations/{uuid}/retry`, the 2-in-flight 422 message, `image_url` and `image_url_expires_at` columns. |
| 004 | **Timeline contract** (minimal): table `webhook_events` with one row per `event_id` holding `generation_id` (uuid, nullable), `event_id` (unique), `type` (string), `status` (`processed`, `duplicate`, `ignored_stale`, `unknown_generation`), `deliveries` (int, >= 1, counts every delivery of that event id), `first_received_at`, `last_received_at`; and `Generation::webhookEvents()` hasMany ordered by `first_received_at`. 005 only reads these. If 004 names differ, only `WebhookEventResource` and the relation call change. |

Merge order: 003 and 004 before 005 code (docs can be written in parallel). 006 (balances) merges after 005; 005 shows no balance and no hold.

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Generate page with a live price range (Priority: P1)

A user keys a request on a keypunch-style form: prompt, size, quality, up to 4 reference image URLs. While they type, a price range printed on "tape" beside the Submit button stays current.

**Why this priority**: seeing the price before submitting is a graded product behaviour (PRODUCT.md positioning).

**Independent Test**: Pest feature test for the Inertia page props; vue-tsc for the form types; manual keyboard-only run.

**Acceptance Scenarios**:

1. **Given** a verified user, **When** they open `/generate`, **Then** the page shows the form with defaults (size `1024x1024`, quality `medium`, no references) and "Estimate appears when you type a prompt."
2. **Given** a non-empty prompt, **When** the user stops typing, **Then** after a 400 ms debounce one `POST /estimate` is sent with the exact prompt (untrimmed), size, quality and reference URLs, and the tape shows `min - max` charge (for example `$0.36 - $0.47`) as returned.
3. **Given** typing continues or options change, **Then** the earlier in-flight estimate request is aborted and only the latest response is shown (a slow old response never overwrites a newer one).
4. **Given** the estimate request fails or returns 503, **Then** the tape says "Estimate unavailable. You can still submit; the price is checked again on submit." and the form stays usable.
5. **Given** 4 reference URLs are present, **Then** the add button is disabled and says "4 of 4"; each row has a remove button; blank rows are dropped before sending.
6. **Given** the user is not an admin, **Then** no Simulate chips are rendered (not hidden by CSS, absent from the DOM). **Given** an admin or reviewer (`is_admin`), **Then** chips for `[succeed]`, `[fail]`, `[slow]`, `[duplicate]`, `[blocked]`, `[overloaded]` are shown; activating one appends the keyword to the prompt (once, with a leading space if needed) and re-runs the estimate.
7. **Given** the page was opened with `?retry={uuid}` for a generation the user may view, **Then** prompt, size, quality and references are prefilled from that generation and a note says "Prefilled from a previous generation. Submitting creates a new one." **Given** another user's uuid, **Then** 403; unknown uuid, 404.

---

### User Story 2 - Submit, land on History with the new row highlighted (Priority: P1)

**Why this priority**: closes the main loop: key, submit, watch.

**Acceptance Scenarios**:

1. **Given** valid input, **When** the user submits, **Then** the button disables while sending (no double submit), `POST /generations` is made through Inertia, and on success the browser is redirected to `/history` with the new case file at the top, highlighted and focused for assistive technology (`aria-current="true"` plus a "New" stamp; the highlight is not colour-only).
2. **Given** the user already has 2 generations in flight, **Then** the Generate page shows, above the form and at all times while that is true, "You have 2 generations in progress. Wait for one to finish before submitting another."; Submit is disabled with that message as its accessible description. The server still enforces the limit (003 returns 422 with its own message; the page shows it under the Submit button if it ever arrives).
3. **Given** validation errors from the server, **Then** each message appears next to its field, the first invalid field receives focus, and nothing is lost from the form.
4. **Given** a guest or unverified user, **Then** the existing auth redirects apply.

---

### User Story 3 - History: case files with status and money (Priority: P1)

**Why this priority**: it is where the user checks that billing is right.

**Acceptance Scenarios**:

1. **Given** a user with generations, **When** they open `/history`, **Then** their generations are listed newest first, 15 per page with "Older" and "Newer" links, as case-file cards showing: short id, created time (local, UTC on hover and in a screen-reader title), prompt (truncated to 2 lines, full on expand), size, quality, reference count, plain status label.
2. **Given** status `pending` (shown as `queued`), `queued`, `processing`, `succeeded`, `failed`, **Then** the label text is exactly that word. **Given** `submitting`, **Then** the label reads `Confirming...` with a rubber-stamp "UNCONFIRMED" mark beside it and a line "Pixelforge has not confirmed this request yet. You are not charged unless it succeeds."
3. **Given** a non-final generation, **Then** the card shows the estimate range as "Estimated $0.36 - $0.47" (nothing about holds; that is 006).
4. **Given** a succeeded generation, **Then** the card shows "Charged $0.47" as plain static text next to the estimate range, a range scale with a marker where the charge landed, and a receipt (US4).
5. **Given** a failed generation, **Then** the card shows "Charged $0.00", the error code, and the stored user message (what happened and that it cost nothing), no receipt, no marker (a text line "Not charged"), and a Retry button.
6. **Given** another user's generations, **Then** they never appear. **Given** an admin, **Then** History still lists only the admin's own generations (the all-users view is 008).
7. **Given** a user with no generations, **Then** an empty drawer says "No records yet." with a link to Generate.
8. **Given** any number, **Then** it never animates (no count-up, no transitions on text content) and is rendered as plain text.

---

### User Story 4 - Receipt and range marker (Priority: P1)

**Acceptance Scenarios**:

1. **Given** the worked example (usage 115 text / 1,530 image / 6,450 output / 8,000 reasoning at rates 5 / 10 / 40 / 12.50 per million), **Then** the receipt lists four lines, each `label, tokens x rate = amount` (text `$0.000575`, image `$0.015300`, output `$0.258000`, reasoning `$0.100000`), a subtotal `$0.373875`, "Service fee 25%" `$0.093469`, "Rounded up to the next cent", and "Charged $0.47".
2. **Given** any usage, **Then** the four line amounts sum exactly to the subtotal, and subtotal x 1.25 rounded up to the cent equals the stored `charged_cents` (checked in a test against the stored value; if they ever differ the receipt shows the stored charge and no breakdown, never a recomputed one).
3. **Given** a charge inside the estimate range, **Then** the marker sits at `(charge - min) / (max - min)` of the scale; the scale is labelled with min and max and a sentence "Within the estimate" / "Below the estimate" / "Above the estimate". **Given** min equals max, **Then** the marker sits at the right end with the same sentence logic.
4. **Given** the position, **Then** it is computed on the server in basis points (integers); the browser does no money arithmetic.
5. **Given** the receipt uses amounts, **Then** the rates used are the frozen rates of that generation, never today's pricing.

---

### User Story 5 - Image: private, signed, with expiry placeholder (Priority: P1)

**Why this priority**: graders look days later; Pixelforge URLs expire after 24 hours.

**Acceptance Scenarios**:

1. **Given** a generation became succeeded with an image URL, **Then** a queued job `StoreGenerationImage` downloads the PNG and stores it on the private disk at `generations/{uuid}.png`, then sets `image_path`. It runs once per generation (a second run does nothing), retries on failure with backoff, and never runs for failed generations.
2. **Given** the job runs, **Then** the response must be 200, `Content-Type` `image/png` and at most 10 MB, otherwise it is not stored and the failure is logged (no secret in the log).
3. **Given** a stored copy exists, **Then** the card shows it through a signed temporary URL valid 15 minutes, only to the owner or an admin; any other user cannot obtain a URL (the History page never contains one for them).
4. **Given** no stored copy yet but the Pixelforge URL has not expired, **Then** the Pixelforge URL is shown.
5. **Given** no stored copy and the Pixelforge URL expired (or missing), **Then** an "Image expired" placeholder card is shown with the reason.
6. **Given** exactly one method `Generation::image()` decides between those three (stored, provider, placeholder) and returns the kind and URL; no controller, resource or component repeats that decision.
7. **Given** repeated polls inside one 15-minute window, **Then** the signed URL string for the same file is identical, so the browser does not reload the image on each poll.
8. **Given** an image has a signed URL, **Then** it has alt text built from the prompt ("Generated image: <first 80 characters of the prompt>").
9. **Given** the storage disk is configured by environment (`local` private disk in development, the Laravel Cloud bucket in production), **Then** no code branches on the environment.

---

### User Story 6 - Webhook event timeline (Priority: P2)

**Acceptance Scenarios**:

1. **Given** a generation with webhook events, **Then** the case file shows an "Event log" with one row per event id: time (local, UTC on hover), event type, outcome in plain words, and "received N times" when `deliveries` > 1.
2. **Given** statuses `processed`, `duplicate`, `ignored_stale`, `unknown_generation`, **Then** the outcome words are "Applied", "Duplicate, ignored", "Late, ignored", "No matching generation" (the last one is only shown if the event has this generation id; unmatched events have none and never appear).
3. **Given** no events (webhooks not delivered yet or only polling), **Then** "No events received. Status is also checked by polling." is shown.
4. **Given** 20 or more events for one generation, **Then** the first 20 show with "Show all" (collapsible, keyboard operable).
5. **Given** the History page loads, **Then** events are eager loaded (no per-card query).

---

### User Story 7 - Retry (Priority: P2)

**Acceptance Scenarios**:

1. **Given** any final generation, **Then** a Retry button (a link) goes to `/generate?retry={uuid}` (US1.7). Retry is not shown for in-flight generations.
2. **Given** the user submits the prefilled form, **Then** a new generation with a new uuid is created; the old case file is unchanged.

---

### User Story 8 - Live updates (Priority: P1)

**Acceptance Scenarios**:

1. **Given** at least one visible generation is not final, **Then** History reloads only the `generations` prop every 3 seconds with Inertia `usePoll`; **Given** all visible generations are final, **Then** polling is stopped; **Given** the tab is hidden, polling pauses (Inertia default).
2. **Given** a status changes between two polls, **Then** a visually hidden `aria-live="polite"` region announces "Generation 3f2a: processing" (short id and new label), once per change, never on first load and never for unchanged cards.
3. **Given** a poll fails (network), **Then** the last data stays, a small "Connection lost, retrying" text appears, and polling continues.
4. **Given** the Generate page, **Then** it does not poll.

---

### User Story 9 - Theme, accessibility, motion (Priority: P1)

**Acceptance Scenarios**:

1. **Given** light and dark modes, **Then** both use the real palette defined in the plan (manila, avocado, harvest gold, burnt orange, kraft; dark: amber on brown-black) as tokens in `app.css`, replacing the neutral 001 values; text pairs meet WCAG AA (4.5:1 body, 3:1 large text and UI borders), verified by a contrast check task.
2. **Given** status, **Then** meaning is never carried by colour alone: every status has its word, and stamps carry text.
3. **Given** `prefers-reduced-motion: reduce`, **Then** the Vue Bits scanline shimmer and image reveal are not rendered at all and no other decorative motion plays (also CSS transitions on decoration are removed); status text and numbers are unchanged.
4. **Given** keyboard only, **Then** every control is reachable in a logical order, focus is always visible, the Simulate chips, reference add/remove, Retry, expand/collapse and pagination work with Enter or Space, and focus moves to the first error after a failed submit.
5. **Given** the viewport is 360 px wide, **Then** there is no horizontal page scroll; the Generate form stacks with the estimate tape above Submit; case-file cards stack their sections; the receipt scrolls only inside its own box if needed.
6. **Given** the Vue Bits components, **Then** they exist in the repo only after the owner approves them (new code), added by copy-in from the shadcn registry, not as an npm package. At most two accents are used: scanline shimmer on a processing case file, image reveal when a new stored image first appears.
7. **Given** the first body comment of `resources/views/app.blade.php`, **Then** it holds the direction contract from `.impeccable/direction-contract.md`.
8. **Given** the build is done, **Then** impeccable runs its finish review and records `DESIGN.md` from the shipped UI (last tasks).

### Edge Cases

- A generation becomes final while the user is on Generate: nothing happens there; History shows it next time.
- Two tabs submit at once: the server's per-user lock (003) decides; the second tab shows the 422 message.
- The prompt is very long (4,000 chars): card shows 2 lines, expand shows all; the estimate request body is not truncated.
- Prompt text and reference URLs are rendered as text only (Vue escaping), never as HTML; reference URLs are shown as text, not auto-fetched in the browser.
- `usage` or frozen rates missing on a succeeded row (should not happen): the card shows the charge and "Itemised receipt unavailable."
- Anonymised user: no effect on their rows; their pages are unreachable anyway.
- The stored copy exists but the disk object was deleted: URL generation succeeds, the image fails to load; the `<img>` `onerror` swaps to the placeholder with "Image could not be loaded."
- Clock skew on `image_url_expires_at`: the comparison uses server time only.
- Costs never animate, including during reduced-motion off.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: `GET /generate` MUST render the Inertia page `Generate` for verified users with props `prefill` (nullable), `inFlightCount`, `isAdmin`, `simulateKeywords` (list, empty for non-admins), `maxInFlight` (2), `maxReferences` (4).
- **FR-002**: The estimate call MUST be debounced 400 ms, abortable, and sent only for a non-empty prompt; the prompt string MUST NOT be trimmed or altered client-side.
- **FR-003**: Simulate chips MUST be rendered only when the server marks the user `is_admin`; the server MUST send the keyword list only to admins. (Chips are a convenience; typing the keyword works for anyone and is not a security boundary.)
- **FR-004**: A successful `POST /generations` from the page MUST redirect to `/history` with flash `generation_id`; History MUST mark that case file as new for that response only.
- **FR-005**: `GET /history` MUST render the Inertia page `History` with the user's own generations, newest first, `simplePaginate(15)`, as `GenerationResource` items, with `webhookEvents` eager loaded.
- **FR-006**: `GenerationResource` MUST expose only: id, short id, status, label, in-flight and final flags, prompt, size, quality, reference count, estimate min/max (cents and formatted), charge (cents and formatted, null until final), receipt, marker, image `{kind, url}`, error code, error message, timestamps (ISO 8601 UTC), events. It MUST NOT expose `user_id`, `pixelforge_id`, raw `rates`, `image_url` (the provider URL), `image_path`, or any internal column.
- **FR-007**: The receipt MUST be built by one class (`app/Generations/Receipt.php`) from the frozen rates and stored usage using the 002 helpers; it MUST NOT use floats.
- **FR-008**: The marker position MUST be computed server-side in integer basis points.
- **FR-009**: `Generation::image()` MUST be the single place that picks stored copy, then unexpired provider URL, then placeholder (see US5).
- **FR-010**: `StoreGenerationImage` MUST be queued after the generation becomes final-succeeded, idempotent, bounded in size, and store on `Storage::disk(config('filesystems.generation_images_disk'))`.
- **FR-011**: A `GenerationFinalized` event MUST be dispatched after commit by the applier when a row becomes final (003 cut it; 005 adds it, 006 adds its own listener), with one listener here that queues the image copy for succeeded rows only.
- **FR-012**: Signed image URLs MUST be generated only for the owner or an admin (policy), valid 15 minutes, with the expiry rounded up to a 15-minute boundary so the URL is stable within the window.
- **FR-013**: The History page MUST poll only while a listed generation is non-final (US8) and MUST reload only the `generations` prop.
- **FR-014**: Local times MUST render in the browser time zone with the UTC value in the `title` and in a visually hidden suffix; the `<time>` element carries the ISO `datetime`.
- **FR-015**: The two Vue Bits accents MUST be gated by a reduced-motion composable and by CSS, MUST be copy-in files under `resources/js/components/vuebits/`, and MUST NOT be added until the owner approves.
- **FR-016**: No money arithmetic MUST be done in JavaScript; the browser only displays server-formatted strings and integer basis points.
- **FR-017**: No new npm or Composer package MUST be added.
- **FR-018**: The pages MUST be reachable from the sidebar ("Generate", "History") and the post-login landing page MUST go to Generate (replaces the placeholder dashboard link).
- **FR-019**: All new routes MUST use `auth` and `verified`; `GET /history` and `GET /generate` need no extra throttle beyond the default web group; the image URL is signed.
- **FR-020**: No balance, hold, buy-credits UI, admin all-users view, or report MUST be added (006, 008).

### Key Entities

- **Generation** (003): gains `image_path` (nullable string) and the method `image()`; keeps everything else.
- **CaseFile** (client type): the TypeScript shape of `GenerationResource`.
- **Receipt**: value object with lines, subtotal, fee, charged; built from usage and frozen rates.
- **WebhookEvent** (004, read only).

## Success Criteria *(mandatory)*

- **SC-001**: A reviewer can submit from Generate and see the new case file highlighted on History without a manual reload (feature test of redirect and props; manual run).
- **SC-002**: The worked example renders the exact receipt of US4.1 (Pest test on `Receipt` and resource).
- **SC-003**: No other user's generation, image URL or event ever appears in another user's props (policy and scoping tests).
- **SC-004**: With Storage and Http faked, a succeeded generation ends with `image_path` set exactly once, and `Generation::image()` returns stored, provider and placeholder in the three right situations.
- **SC-005**: Polling starts only with a non-final row and stops when all are final (manual check plus a typed pure function `hasNonFinal`).
- **SC-006**: With reduced motion on, neither accent mounts (manual check in both modes) and `vue-tsc` passes.
- **SC-007**: Axe or equivalent manual pass finds no AA contrast failure in either theme on both pages; screenshots at 1280 and 360 px in light and dark are in the README later.
- **SC-008**: `composer quality-gate` passes; impeccable finish review and `DESIGN.md` are done.

## Assumptions

- Inertia 3 provides `usePoll` (the repo has `@inertiajs/vue3` ^3.0.0); `@vueuse/core` is already installed and gives `useMediaQuery`.
- Pixelforge image URLs are HTTPS PNG links valid 24 hours (003 data model).
- Sidebar and layout from 001 are reused; the punch-card look is built with Tailwind utilities and tokens, not a new component library.
- Chips send the six keywords in the brief: `[succeed]`, `[fail]`, `[slow]`, `[duplicate]`, `[blocked]`, `[overloaded]`.
- 3 s polling is acceptable for the hibernating Starter deployment (owner decision in the take-home notes).

## Out of Scope

- Webhook route and storage (004); ledger, holds, balance display, "cannot afford" (006); deploy and reviewer command (007); admin report (008).
- Real-time push (no Reverb), image editing, download/share buttons, bulk delete, search or filters on History.
- A JavaScript test runner (none installed; adding one needs owner approval).

## Open questions

1. **Receipt shows provider-rate amounts to users.** PRODUCT.md says provider costs live in the admin report, but "every cent accounted for" and the itemised receipt need per-line amounts, and charged cents cannot be split per line without rounding drift. Default here: show provider-rate line amounts, the 25% fee and the rounding step. Alternative: tokens and rates only, no line amounts. Needs the owner's call before the receipt UI task (T033).
2. **Who owns `GenerationFinalized`?** 003's skeptic round cut it and assigned it to 006; 005 needs it earlier. Default: 005 adds it (merge order 005 before 006); 006 only adds a listener.
3. **Vue Bits approval.** Which two components, and is the shadcn registry copy-in acceptable? Nothing is added until approved; the UI works without them.
4. **Fonts.** Default is a system typewriter/monospace stack for record data and the existing Instrument Sans for prose (no new font download). OK, or add one webfont?
5. **Retry via `?retry=` query** vs the 003 JSON endpoint: default server-side prefill using the same `Generation::retryInput()` method that 003's retry route uses (one source of truth). The JSON route stays for API use.
6. **Image host check.** Default: require `https` on the provider URL before downloading; no host allow-list because the host is not documented. Add an allow-list if the owner knows it.
