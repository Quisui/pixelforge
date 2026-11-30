---
name: Pixelforge
description: Modern HUD console for image generation and exact visible costs.
colors:
    action: '#2662d9'
    action-foreground: '#ffffff'
    primary-dark: '#8bb8ff'
    teal-dark: '#2eb88a'
    cyan: '#2a9d90'
    background-dark: '#0a0a0a'
    foreground-dark: '#fafafa'
    card-dark: '#111717'
    border-dark: '#262626'
    input-dark: '#65827f'
    secondary-dark: '#182323'
    muted-foreground-dark: '#a4b5b5'
    accent-dark: '#17352d'
    accent-foreground-dark: '#80dfbd'
    destructive-dark: '#ff91b1'
    background-light: '#ffffff'
    foreground-light: '#0a0a0a'
    card-light: '#fafafa'
    border-light: '#c2cdcc'
    input-light: '#778786'
    secondary-light: '#f0f4f4'
    muted-foreground-light: '#526161'
    accent-light: '#e6f4f0'
    accent-foreground-light: '#176449'
    teal-light: '#176c63'
    destructive-light: '#b4234b'
typography:
    headline:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: 'clamp(1.75rem, 3vw, 2.75rem)'
        fontWeight: 650
        lineHeight: 1.15
        letterSpacing: '-0.02em'
    title:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '1.125rem'
        fontWeight: 600
    body:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '1rem'
    secondary:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '0.875rem'
    label:
        fontFamily: "'Share Tech Mono', 'SFMono-Regular', Consolas, monospace"
        fontSize: '0.8125rem'
        fontWeight: 600
rounded:
    panel: '8px'
    control: '6px'
    pill: '999px'
spacing:
    '2': '8px'
    '3': '12px'
    '4': '16px'
    '5': '20px'
    '6': '24px'
    '7': '28px'
    '8': '32px'
components:
    button-primary:
        backgroundColor: '{colors.action}'
        textColor: '{colors.action-foreground}'
        rounded: '{rounded.control}'
        height: '36px'
        padding: '8px 16px'
    button-primary-large:
        backgroundColor: '{colors.action}'
        textColor: '{colors.action-foreground}'
        rounded: '{rounded.control}'
        height: '40px'
        padding: '0 24px'
    status-pill:
        typography: '{typography.label}'
        rounded: '{rounded.pill}'
        padding: '0.3rem 0.75rem'
---

# Design System: Pixelforge

## Overview

**Creative North Star: "Modern HUD"**

Pixelforge uses the Modern HUD v4 direction in `.impeccable/direction-contract.md`. A clean image generation console puts prompts, generation status, and exact costs in the foreground. Dark glass panels refract an authored low-alpha teal SVG grid and field behind the workspace and use thin teal/cyan edge lights; light mode uses solid pale panels without glow.

System sans carries headings and body text. Small technical readouts use self-hosted Share Tech Mono. Motion belongs to panel edges, headings, processing indicators, and newly stored images. Amounts remain static and high contrast.

**Key Characteristics:**

- Dark-first near-black ground with white text and restrained teal/cyan edges.
- Separate blue action and readable link tokens.
- Static tabular money and visible status text in both themes.

## Colors

The frontmatter records the reused theme values from `resources/css/app.css`. Theme suffixes describe alternatives, not additional accents.

### Primary

Action blue and white action text stay constant in both themes. Dark links and focus rings use the lighter primary blue; light links and focus rings use action blue. Never replace dark link text with the filled-button blue.

**The Action and Link Rule.** Use action tokens for filled blue buttons. Use primary tokens for links and focus rings; dark mode needs the lighter primary blue.

### Secondary

Teal marks processing text, selected options, and event markers. Cyan supplies the thin panel edge. Success uses accent fill and accent foreground. Failures use destructive text; status meaning also appears in words.

### Neutral

Background, foreground, card, border, input, secondary, and muted-foreground tokens change together with the theme. Dark cards have a low-opacity gradient; light cards use a solid card fill. Input strokes are stronger than panel borders. Accent colors support selected and hovered controls.

## Typography

The heading and body family is the system sans stack recorded above. This is an explicit owner choice. Share Tech Mono loads only from the self-hosted WOFF2 file and stays in small technical text.

Page headings use the fluid headline role. Section titles use semibold sans at 18px or 20px. Body copy uses 16px; secondary descriptions and controls use 14px. Status pills use the label role. The available balance uses 36px semibold sans; estimates use 20px bold sans. All money uses tabular numerals.

**The Small Mono Rule.** Reserve Share Tech Mono for small readouts, labels, IDs, and technical codes. Headings and body use system sans.

## Layout

The workspace is full width with an 88rem maximum and centered margins. Its padding scales with `clamp(1rem, 3vw, 3rem)`. Page headings wrap, have a 24px gap, and leave 32px below. Shared panels use 20px padding, increasing to 32px at the 640px breakpoint. The spacing scale supports compact controls and 24px or 32px gaps between groups.

Generate stacks its form and estimate below 64rem. At 64rem, it uses a flexible form column plus a 20rem estimate column, with a 24px gap. The estimate sticks 24px below the viewport top. History remains a vertical list with 32px gaps; card contents split into image and details at 64rem. Credits keeps a balance panel, a panel of three wrapping purchase buttons, and a divided ledger.

The desktop sidebar is 16rem wide and collapses to an icon rail. Below the 768px breakpoint it becomes an 18rem drawer. Preserve the existing navigation, page order, and responsive behavior.

## Elevation & Depth

Dark workspace pages use `/images/hud-ground.svg`, an authored static teal grid and field. Light mode omits the ground. Dark panels use a 62–72% opaque diagonal fill and 12px backdrop blur so the ground diffuses through the glass, with a faint inset teal highlight and a low black shadow. Browsers without backdrop-filter use solid panels without the inset bevel. A cyan top edge has a restrained glow. Light panels use solid fill with no panel shadow, edge glow, or backdrop blur. Reduced motion, increased contrast, and forced colors remove the dark material effects.

**The Static Money Rule.** Amounts use foreground-colored system sans with tabular numerals. Never animate, blur, glow, or transition money, including through a parent. Panel mount animation belongs on the edge pseudo-element.

The edge pseudo-element flickers once on mount for 360ms using stepped opacity and blur. Headings reveal with a 700ms stepped clip once per mount. In-flight status dots pulse over 1.8s. A translucent teal band sweeps across the clipped image/status column of processing cards over 2.5s, never across estimates or charges. Newly stored images reveal over 650ms using opacity, blur, and clipping. `prefers-reduced-motion` disables all animation and transitions. The processing band, workspace ground, and image reveal are also disabled for increased contrast and forced colors.

## Sound and motion

UI sound is off by default. The header's visible Sound button uses a speaker icon and `aria-pressed`, with an on/off preference stored under `hud-sound`. Storage reads and writes use `try/catch`; blocked storage leaves the current toggle usable. One shared `useHudSound` composable synthesizes low-volume sine tones with Web Audio, without audio files or packages. Submit plays a soft 440 Hz blip, a succeeded status observed by polling plays a rising 523.25/659.25 Hz chime, a failed status plays a short 174.61 Hz tone, and a successful purchase response plays an 880/1046.5 Hz double ping. Each tone lasts 130ms with a short gain envelope and a 0.025 peak gain.

The AudioContext opens only after a trusted pointer or keyboard gesture, including activating Sound. A saved preference never opens audio or plays a sound on page load. Existing terminal records and newly loaded history pages stay silent. Disabling sound closes the context and discards pending tones. Sound is optional when the browser or audio device is unavailable.

A changed status pill flashes for 480ms, with a restrained glow only in dark mode. The estimate track's decorative fill counts in from left to right over 420ms when an estimate arrives. A successful purchase pulses only the balance panel's edge for 520ms. Sidebar active underlines slide in over 220ms; only dark mode adds a faint glow. No amount or parent containing an amount animates, transitions, blurs, or glows.

Both `prefers-reduced-motion: reduce` and the browser's Save-Data preference disable all motion and sound, including the round-2 accents. The Sound toggle is disabled while either preference applies. Changes take effect during the session; sounds suppressed during that time are never queued for later. Increased contrast and forced colors retain the existing material safeguards and remove status and navigation glow.

Round 3 review verdict: pass against S1–S4 and the v4 direction contract. The production build and `composer quality-gate` pass, including `vue-tsc`, 666 Pest tests, and dependency audits. Browser checks against the production assets with mocked client responses cover all four sounds, gesture-only audio creation, keyboard use, persistence, storage failures, reduced motion, Save-Data, static money, and desktop/mobile layouts. Physical speaker loudness remains a manual check.

## Shapes

Panels, prompt fields, image frames, and option rows use the panel radius. Standard buttons, inputs, and navigation items use the smaller control radius. Status pills and small badges are fully rounded. Panel edges and dividers are 1px; selected options add a teal outline. Selected history cards use a 2px primary outline with a 4px offset.

## Components

### Buttons

Filled actions use the dedicated action pair, 14px medium sans, and a 36px height. The large submit action is 40px high and fills the estimate column. Hover reduces the action fill to 90% opacity. Outline buttons use the background and input/border roles, then accent fill on hover. Ghost controls use accent fill on hover; link controls use primary text with an underline on hover. Disabled buttons have 50% opacity and ignore pointer input.

Shared controls show a 3px half-opacity ring and ring-colored border on keyboard focus. Preserve the global 2px focus outline with its 3px offset wherever component styles do not replace it.

### Chips

Reviewer keyword chips are small outline buttons with mono text. Status pills pair a written label with a dot. Processing uses teal on accent fill; succeeded uses accent foreground; failed uses destructive text. Only in-flight dots pulse. Dot glow exists only in dark mode and disappears under the accessibility media preferences.

### Cards / Containers

Use the shared glass treatment described above. History cards separate their header, image/details area, and collapsible receipt/event log with neutral rules. Animate only the edge during panel entry. Keep money descendants untouched.

### Inputs / Fields

Standard inputs are 36px high with horizontal padding of 12px, a 1px input stroke, and the control radius. They use 16px text below 768px and 14px above. Dark inputs use input color at 30% opacity. The prompt textarea uses background fill, the panel radius, 0.9rem padding, and 1.7 line height. Selected option rows use accent fill and a teal border/outline. Invalid inputs use destructive borders and rings; placeholders use muted foreground at full opacity.

### Navigation

Generate, History, and Credits sit in the sidebar with line SVG icons and 14px sans labels. Active items use sidebar accent fill, medium text, and an inset border. Hover uses the same accent family. Keep the existing icon collapse and mobile drawer.

### Money readouts

Use the shared money style for estimates, balance, holds, purchases, ledger amounts, and final charges. It forces foreground text, system sans, tabular numerals, and no shadow, animation, transition, or filter. EstimateCard places a static min-to-max track above its money text, sharing the RangeScale track styling without glow. Only the decorative track fill counts in; the money text stays static. Receipt line amounts and subtotal use at least 14px tabular text; Charged uses at least 16px. Status and decoration must never change the readability of an amount.

## Do's and Don'ts

### Do:

- Do use the shared panel, button, input, and navigation patterns in both themes.
- Do preserve visible focus, written status labels, live announcements, and reduced-motion behavior.
- Do keep estimates, balances, purchase amounts, and charges static and legible.

### Don't:

- Don't use orange, peach, rust, yellow, scanline overlays, or background noise.
- Don't use Young Serif, large mono headings, external fonts, or franchise names, logos, characters, or look-alikes.
- Don't add glow in light mode or animate panel contents that contain money.

### Admin report

Report uses the workspace heading, `hud-panel` surfaces for the range form, availability notice and both tables, existing inputs and outline download buttons. Both semantic tables have captions, scoped headers and totals; numeric cells use the `money` utility for static, high-contrast tabular figures without glow or animation. Each table scrolls in its own labelled, keyboard-focusable region at phone widths. UTC dates and exact differences stay visible; matches use a check mark and text, unavailable comparisons include recovery guidance, and possible midnight shifts are labelled. The sidebar places Report after Credits for admins only.
