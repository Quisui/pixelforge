# Implementation Plan: Generate and History UI

**Branch**: `005-history-ui` | **Date**: 2026-11-29 | **Spec**: [spec.md](spec.md)

## Summary

Two Inertia pages (`Generate`, `History`), two thin controllers, one resource that is the only shape the browser sees, one `Receipt` class for the itemised money, one `Generation::image()` method for the image source, and one queued job that copies the PNG to a private disk. All money is formatted on the server; the browser shows strings and basis points. Theme is the Punch-Card Records Office from `.impeccable/direction-contract.md`, real palette in `app.css`. No new package; two Vue Bits accents are copied in only after owner approval. impeccable runs a finish review and writes `DESIGN.md` at the end.

## Technical Context

**Language/Version**: PHP 8.4, Laravel 13.44, Vue 3.5, TypeScript, Inertia 3 (`usePoll`), Tailwind, shadcn-vue, `@vueuse/core`.
**Storage**: PostgreSQL 17 (one new nullable column `generations.image_path`); images on `Storage::disk()` chosen by env.
**Testing**: Pest on Postgres, test database `pixelforge_test_005` (`DB_DATABASE=pixelforge_test_005`); Inertia assertions (`assertInertia`) for page props; `vue-tsc` (`npm run build` first, it regenerates Wayfinder routes) for types; manual keyboard, reduced-motion and screenshot passes (no JS test runner installed).
**Target Platform**: desktop browsers first, works at 360 px.
**Constraints**: costs never animate; no JS money arithmetic; labels exactly queued/processing/succeeded/failed (+ `Confirming...`).
**Scale/Scope**: 2 pages, about 14 components, 1 job, 1 migration, about 45 Pest tests.

## Constitution Check

| Principle | Status |
|---|---|
| I Money correctness | Receipt built from frozen rates + stored usage with 002 integer helpers; if recomputed charge differs from stored, show stored charge and no breakdown (never a guess). No floats in PHP, SQL, or JS; marker is integer basis points. |
| II Idempotency | Image copy is idempotent (skips if `image_path` set); Submit button disabled while sending; server's idempotency unchanged. |
| III Resilience | Poll failures keep last data; estimate failure never blocks submit; image copy retries with backoff and gives up cleanly (placeholder). |
| IV Test-first | Tasks are test then code per story; Pest for controllers/resources/job/`image()`; vue-tsc for types. |
| V Simplicity | No new package; one method for image source (no factory class, no strategy objects); one resource; Vue Bits only 2 accents, owner-approved. |
| VI Security | Policy for page rows, retry prefill and signed URLs; resource whitelist (no provider URL, no ids); text-only rendering of prompt/URLs; chips admin-only (convenience, not a boundary). |
| VII UX clarity | Plain status words, `Confirming...` + stamp, static costs, errors say what happened and that it cost $0, aria-live, keyboard, reduced motion, light/dark. |
| VIII Theme | Original; no Loki/TVA/Miss Minutes names, logos, quotes or clock mascot (checked in finish review). |

No violations. Open questions (spec) do not block planning; defaults are stated.

## Design

### Backend

| File | Responsibility |
|---|---|
| `database/migrations/..._add_image_path_to_generations_table.php` | nullable `image_path` string. |
| `config/filesystems.php` | add disk `generation_images` (driver local, root `storage/app/private/generations`, `serve` true, visibility private) and key `generation_images_disk` = `env('GENERATION_IMAGES_DISK', 'generation_images')`. In production set to the Laravel Cloud bucket disk (007 wires the env). |
| `app/Models/Generation.php` (edit) | `image(): array{kind: 'stored'\|'provider'\|'expired'\|'none', url: ?string}`: stored copy if `image_path` set and file exists in the disk -> `temporaryUrl`; else provider URL while `image_url_expires_at` is in the future; else `expired` (succeeded) or `none` (not succeeded). Also `retryInput(): array` (the four fields; reused by 003's retry route and Generate prefill) and `webhookEvents()` is 004's. |
| `app/Generations/Receipt.php` | `final readonly`; `fromGeneration(Generation): ?self`; lines (label, tokens, rate string, amount string), subtotal, fee, rounding note, charged. `markerBasisPoints(Generation): ?int`. Pure integer math via 002 `Nanodollars`/`Charge`. |
| `app/Events/GenerationFinalized.php` | event with the Generation (seam named in 003). |
| `app/Generations/GenerationStateApplier.php` (edit) | after commit, when the row became final, `GenerationFinalized::dispatch($generation)`. One line plus one test. |
| `app/Listeners/QueueImageCopy.php` | if succeeded and `image_url` set, dispatch `StoreGenerationImage`. |
| `app/Jobs/StoreGenerationImage.php` | `ShouldQueue`, `ShouldBeUnique` by uuid; `tries 5`, backoff 10/30/90/300; guard `image_path` null; HTTPS only; `Http::timeout(30)->get`; checks 200, `image/png`, size <= 10 MB; `Storage::disk(...)->put("generations/{$id}.png", $body)`; saves `image_path`; permanent failure (404, 410, bad type) logs and ends (placeholder shows). |
| `app/Http/Resources/GenerationResource.php` | whitelist from FR-006; `image` from `Generation::image()`; `receipt`, `marker` from `Receipt`; events via `WebhookEventResource`. |
| `app/Http/Resources/WebhookEventResource.php` | `{event_id, type, outcome, outcome_label, deliveries, first_received_at, last_received_at}`. Only file that knows 004's column names. |
| `app/Http/Controllers/GenerateController.php` | `create(Request)`: props from FR-001; `?retry=` handled with `Gate::authorize('view', $generation)` then `retryInput()`. |
| `app/Http/Controllers/HistoryController.php` | `index(Request)`: `$request->user()->generations()->with('webhookEvents')->latest()->simplePaginate(15)`; flash `generation_id` as `highlight`; resource collection. |
| `app/Http/Controllers/GenerationController.php` (003, edit) | Inertia `store` redirects to `route('history')` with flash `generation_id` (was: back). |
| `routes/web.php` | `GET generate`, `GET history` under `auth`, `verified`; `Model::preventLazyLoading()` already on in non-production (check in T002). |

Why these seams: `Generation::image()` is the one decision point asked for (stored, provider, placeholder). The disk is Laravel's filesystem factory; no custom factory class. README later names the patterns: Factory/Adapter (`Storage::disk`), Eloquent factories in tests, Observer/Event (`GenerationFinalized`), Resource (presenter), value object (`Receipt`).

### Image signed URL stability

`temporaryUrl($path, $expiry)` signs the expiry, so each call differs. `image()` rounds expiry up to the next 15-minute boundary (`now()->ceilMinutes(15)->addMinutes(15)` equivalent, so lifetime is 15-30 min). Polls inside the window return the same string. The page reloading after 30 min gets a fresh URL.

### Frontend

```text
resources/js/pages/Generate.vue          form + tape + chips + in-flight notice
resources/js/pages/History.vue           drawer of case files, polling, live region
resources/js/components/generate/{PromptField,OptionColumns,ReferenceUrls,EstimateTape,SimulateChips}.vue
resources/js/components/history/{CaseFile,StatusLabel,Stamp,RangeScale,ReceiptTape,EventLog,GenerationImage,LocalTime}.vue
resources/js/components/vuebits/{ScanlineShimmer,ImageReveal}.vue     (owner approval, copy-in)
resources/js/composables/{useEstimate,useGenerationPolling,usePrefersReducedMotion,useStatusAnnouncer}.ts
resources/js/types/generation.ts          CaseFile, Receipt, EventRow, ImageSource
resources/js/lib/generation.ts            hasNonFinal(), statusTransitions() (pure, typed)
```

- `useEstimate(form)`: watches prompt/size/quality/references, 400 ms debounce, `AbortController`, `fetch` with `X-XSRF-TOKEN`, returns `{state: 'idle'|'loading'|'ready'|'error', range}`. Ignores out-of-order responses.
- `useGenerationPolling(generations)`: `usePoll(3000, {only: ['generations']}, {autoStart: false})`; a `watch` on `hasNonFinal` calls `start`/`stop`; `onError` sets `connectionLost`.
- `useStatusAnnouncer(generations)`: keeps previous `{id: status}` map; emits messages for changes into one `aria-live="polite"` `role="status"` element in `History.vue`.
- `usePrefersReducedMotion`: `useMediaQuery('(prefers-reduced-motion: reduce)')`; Vue Bits components wrapped in `v-if="!reduced"`; CSS `@media (prefers-reduced-motion: reduce)` zeroes decorative animation as a second guard.
- `LocalTime`: `<time :datetime="iso" :title="utc">` with `Intl.DateTimeFormat` local format and `<span class="sr-only"> (UTC ...)</span>`.
- `StatusLabel`: text from the resource `label`; stamp only for `Confirming...`; each status has a distinct border style plus the word.
- Forms use Inertia `useForm`; `form.post('/generations')`; errors via existing `InputError`; focus first error with `nextTick`.

### Layout and look (first viewport, from the contract)

- Generate: left a ruled card-stock form (80-column feel: monospace prompt, size and quality as "punched column" radio groups made of real radio inputs), right an adding-machine tape (estimate range, line "Price checked again on submit") beside the Submit lever (a real button). Recent records are not shown here (History link instead) to keep one data source.
- History: a card drawer; each case file is a manila card with a salmon top stripe; left status block and image (microfiche glass frame), centre prompt and money, right or below receipt tape and event log. On phones the sections stack.
- Costs: monospace tabular numerals, static.

### Palette (tokens in `resources/css/app.css`, replacing 001's neutral values)

| Token | Light (manila office) | Dark (microfiche glass) |
|---|---|---|
| background | `oklch(0.95 0.03 92)` manila | `oklch(0.17 0.015 55)` brown-black |
| card | `oklch(0.975 0.022 92)` | `oklch(0.21 0.02 55)` |
| foreground | `oklch(0.24 0.03 60)` brown ink | `oklch(0.88 0.11 85)` amber |
| muted-foreground | `oklch(0.42 0.03 65)` | `oklch(0.72 0.08 82)` |
| primary (stamp, Submit) | `oklch(0.46 0.13 45)` burnt orange | `oklch(0.80 0.15 80)` amber (dark text on it) |
| accent (avocado, success mark) | `oklch(0.45 0.09 125)` | `oklch(0.72 0.12 125)` |
| gold (decor only) | `oklch(0.80 0.15 85)` | `oklch(0.80 0.15 85)` |
| salmon stripe (decor) | `oklch(0.80 0.09 45)` | `oklch(0.55 0.09 45)` |
| border (kraft) | `oklch(0.78 0.05 75)` | `oklch(0.38 0.04 65)` |
| destructive (failed) | `oklch(0.48 0.17 27)` | `oklch(0.72 0.16 30)` |

Values are a first pass; task T052 measures contrast and adjusts. Gold and salmon are decoration only (never text). Status colour is never the only signal.

### Motion

Only two accents, both decorative, both removed under reduced motion: scanline shimmer on a processing case file; image reveal when a stored image first appears (not on load of an already-seen image). No other animation. Costs, statuses and counters never animate.

## Contracts

`GET /generate[?retry=uuid]` -> Inertia `Generate`. `GET /history[?page=n]` -> Inertia `History` with `generations` (resource collection with simple pagination), `highlight` (uuid or null), `connection` unaffected. Partial reload key `generations` (polling). Image GET is the signed storage route of the disk (Laravel's `local` disk with `serve`); no app route is added by hand.

`GenerationResource` (JSON per item):

```text
id, short_id, status, label, is_final, is_in_flight, prompt, size, quality, reference_count,
estimate {min_cents, max_cents, min, max}, charge {cents, formatted} | null,
marker {basis_points, verdict: below|within|above} | null,
receipt {lines[{label,tokens,rate,amount}], subtotal, fee, rounding, charged} | null,
image {kind: stored|provider|expired|none, url|null},
error {code, message} | null, created_at, completed_at,
events[{event_id,type,outcome,outcome_label,deliveries,first_received_at,last_received_at}]
```

## Project Structure

```text
specs/005-history-ui/{spec,plan,research,data-model,tasks,analyze}.md, checklists/requirements.md
app/{Generations/Receipt.php, Events/GenerationFinalized.php, Listeners/QueueImageCopy.php, Jobs/StoreGenerationImage.php}
app/Http/{Controllers/{GenerateController,HistoryController}.php, Resources/{GenerationResource,WebhookEventResource}.php}
database/migrations/*_add_image_path_to_generations_table.php
resources/js/{pages,components/{generate,history,vuebits},composables,lib,types}/...
tests/Feature/{History,Generate,Images}/*, tests/Unit/Generations/ReceiptTest.php
```

## Finish (impeccable)

Last phase: run `impeccable-finish-reviewer` against `.impeccable/direction-contract.md` and screenshots (light/dark, 1280 and 360 px), fix the material findings, then `impeccable-documenter` writes `DESIGN.md` from the shipped UI. Unreviewed and undocumented is unfinished (contract FINISH line).

## Complexity Tracking

None. Rejected: an `ImageSource` interface with three classes (one method with three branches is clearer), a frontend store (Inertia props suffice), a websocket (owner: 3 s polling), Vitest (not installed, needs approval), per-line cent allocation (rounding drift; see Open question 1), CSS-hiding admin chips (must be absent from DOM).
