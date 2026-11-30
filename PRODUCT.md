# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Primary: PromptEdit's CTO and CEO evaluating a take-home assessment in a desktop browser. They log in as the reviewer, submit generations with test keywords (`[fail]`, `[slow]`, `[duplicate]`, `[blocked]`, `[overloaded]`, `[succeed]`), and check every charge against Pixelforge's own records.

Secondary (fictional): a creator who generates images with Pixelforge through this app, pays in credits (US dollars), and has to trust what they are charged.

## Product Purpose

An image generation app on top of Pixelforge, a simulated async AI image API. Users write a prompt, pick size, quality and up to four reference image URLs, see a price range before submitting, then follow the generation to its result. Success means every generation is billed at exactly the right amount, never twice, and failures are free, and the user can see that this is so.

## Positioning

Every cent accounted for. A price range before submitting, an itemised receipt afterwards (text, image, output and reasoning tokens), and a visible trail of every webhook event, including the duplicates and late arrivals that were ignored.

## Operating Context

- Pixelforge is asynchronous. Generations move queued → processing → succeeded or failed over seconds to minutes, so pages show live status.
- Webhooks arrive at least once, possibly duplicated and out of order. Polling is the fallback.
- Credits are US dollars. Packs are fake purchases of $5, $10 and $25. New users start with $1 and the reviewer with $10.
- Graders look days after generation, so images are kept in the app's own storage.

## Capabilities and Constraints

- Stack: Laravel 13, Vue 3 with Inertia, TypeScript, Tailwind, shadcn-vue (Vue starter kit), Postgres. Deployed on Laravel Cloud.
- Status labels are exactly queued, processing, succeeded, failed. A local "Confirming…" state covers submits Pixelforge has not confirmed yet.
- User charges are whole cents, always shown as plain static text. Provider costs are exact to the nanodollar and appear in the admin report.
- Desktop-first, works at phone width. Light and dark modes.
- No new packages without the owner's approval. Vue Bits components are pre-approved, for 2–3 accents only.
- Terminology: generation, estimate (range), hold, charge, provider cost, reviewer.

## Brand Commitments

- Modern HUD v4, governed by `.impeccable/direction-contract.md`. A clean image generation console with a holographic status layer and exact, visible costs.
- Dark-first near-black (#0a0a0a), white text (#fafafa), neutral borders (#262626), and 8px panel corners. Glass cards have thin teal/cyan edge lights (#2eb88a / #2a9d90). Blue (#2662d9) anchors primary actions. Light mode uses white ground, dark text, and no glow. No orange, peach, rust, yellow, scanline overlays, or background noise.
- Body and headings use system sans. Self-hosted Share Tech Mono is reserved for small labels, IDs, and technical readouts.
- Motion: hologram edge flicker on mount, headings typed once, a processing scan beam, pulsing in-flight status dots, and image materialization on success. Reduced motion disables every effect.
- Money rule: charges, estimates, balances, and purchase amounts remain static, high-contrast tabular numerals with no glow. Decorative panel motion never animates their contents.
- Original identity. No franchise names, logos, characters, or look-alike mascots.

## Evidence on Hand

- Real data comes only from Pixelforge generations. Do not invent testimonials, customers, usage numbers or reviews.

## Product Principles

1. Money first. Any number the user is charged is exact, explained and final.
2. Show the machinery. Status, events and costs are visible, not hidden behind "processing…".
3. Honest failure. Errors name what happened and what it cost (usually $0).
4. Correctness ahead of polish. Theming serves clarity.

## Accessibility & Inclusion

WCAG AA contrast in both modes. Status changes announced via aria-live. Full keyboard use. `prefers-reduced-motion` disables all decorative motion.
