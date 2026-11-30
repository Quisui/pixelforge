---
name: Pixelforge
description: A retro-warm modern workspace with clear status and exact charges.
colors:
    background: '#f6f1e7'
    foreground: '#2b211c'
    card: '#fffcf7'
    primary: '#b74622'
    primary-foreground: '#fffcf7'
    orange: '#c8562b'
    olive: '#6b7a3a'
    teal: '#2f6f6b'
    secondary: '#ebe5db'
    muted-foreground: '#6b5d52'
    accent: '#e3e9df'
    accent-foreground: '#384728'
    destructive: '#a82d25'
    destructive-foreground: '#fffcf7'
    border: '#d2c7b9'
    input: '#8e8072'
    sidebar: '#eee8dd'
    sidebar-accent: '#e0d7ca'
    dark-background: '#1e1714'
    dark-foreground: '#f6f1e7'
    dark-card: '#2a211c'
    dark-primary: '#f09872'
    dark-primary-foreground: '#2b211c'
    dark-orange: '#ee946c'
    dark-olive: '#b2c17d'
    dark-teal: '#8ac2b9'
    dark-secondary: '#382e27'
    dark-muted-foreground: '#c3b5a7'
    dark-accent: '#344034'
    dark-accent-foreground: '#d2e3be'
    dark-destructive: '#ffaca3'
    dark-destructive-foreground: '#2b211c'
    dark-border: '#57493e'
    dark-input: '#a19080'
    dark-sidebar: '#241c18'
    dark-sidebar-accent: '#382e27'
typography:
    headline:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: 'clamp(1.75rem, 3vw, 2.75rem)'
        fontWeight: 650
        lineHeight: 1.15
        letterSpacing: '-0.035em'
    title:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '1.125rem'
        fontWeight: 600
        lineHeight: '1.75rem'
    body:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '1rem'
        lineHeight: '1.5rem'
    body-small:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '0.875rem'
        lineHeight: '1.25rem'
    label:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '0.875rem'
        fontWeight: 500
        lineHeight: '1.25rem'
    status:
        fontFamily: "'Avenir Next', 'Segoe UI', system-ui, sans-serif"
        fontSize: '0.8125rem'
        fontWeight: 600
    technical:
        fontFamily: "'SFMono-Regular', Consolas, 'Liberation Mono', monospace"
        fontSize: '0.875rem'
        lineHeight: '1.25rem'
rounded:
    sm: '0.5rem'
    md: '0.625rem'
    lg: '0.75rem'
    full: '999px'
spacing:
    2: '0.5rem'
    3: '0.75rem'
    4: '1rem'
    5: '1.25rem'
    6: '1.5rem'
    7: '1.75rem'
    8: '2rem'
components:
    button-primary:
        backgroundColor: '{colors.primary}'
        textColor: '{colors.primary-foreground}'
        typography: '{typography.label}'
        rounded: '{rounded.md}'
        padding: '0.5rem 1rem'
        height: '2.25rem'
    button-outline:
        backgroundColor: '{colors.background}'
        textColor: '{colors.foreground}'
        typography: '{typography.label}'
        rounded: '{rounded.md}'
        padding: '0.5rem 1rem'
        height: '2.25rem'
    button-ghost:
        textColor: '{colors.foreground}'
        typography: '{typography.label}'
        rounded: '{rounded.md}'
        padding: '0.5rem 1rem'
        height: '2.25rem'
    button-link:
        textColor: '{colors.primary}'
        typography: '{typography.label}'
        rounded: '{rounded.md}'
        padding: '0.5rem 1rem'
        height: '2.25rem'
    input:
        rounded: '{rounded.md}'
        padding: '0.25rem 0.75rem'
        height: '2.25rem'
    card:
        backgroundColor: '{colors.card}'
        textColor: '{colors.foreground}'
        rounded: '{rounded.lg}'
        padding: '1.5rem'
    status-pill:
        backgroundColor: '{colors.secondary}'
        textColor: '{colors.foreground}'
        typography: '{typography.status}'
        rounded: '{rounded.full}'
        padding: '0.3rem 0.75rem'
---

# Design System: Pixelforge

## Overview

**Creative North Star: "Retro-warm modern"**

Retro-warm modern pairs contemporary, rounded controls with cream, espresso, burnt orange, olive and teal. The warmth comes from color and restrained accents; the interface remains a calm, legible creative tool. System fonts are an explicit owner-approved choice.

Costs and status take priority over decoration. Generous spacing separates form sections and generation records, while compact labels and tabular numbers make estimates and final charges easy to compare. No physical-material metaphor is part of the system.

**Key Characteristics:**

- Warm neutrals with restrained orange, olive and teal accents.
- Modern rounded components and clear bordered groups.
- Static tabular money, plain status pills and readable event lists.
- Light and dark themes with visible keyboard focus and reduced-motion support.

## Colors

Warm neutral surfaces carry restrained burnt orange actions, olive selection tones and teal progress cues. Frontmatter records the source CSS literals; `dark-` entries are overrides, not a separate palette to mix into light surfaces. Semantic aliases in `resources/css/app.css` remain authoritative when a role inherits another role.

### Primary

- **Burnt Orange Action** (`primary`, `primary-foreground`): contrast-adjusted action fill, links and focus color. This differs deliberately from the brighter decorative orange in the direction contract.
- **Lifted Orange Action** (`dark-primary`, `dark-primary-foreground`): dark-theme action pair.

### Secondary

- **Olive** (`olive`, `dark-olive`): the central segment of the heading accent stripe.
- **Soft Olive** (`accent`, `accent-foreground` and dark overrides): selected options, successful status, navigation hover and secondary emphasis.

### Tertiary

- **Teal** (`teal`, `dark-teal`): processing status, selected-option outline, decorative progress line and final stripe segment.
- **Decorative Orange** (`orange`, `dark-orange`): the first segment of the thin heading stripe.
- **Error Red** (`destructive` and its paired foreground): failed status and field errors. Error wording remains visible alongside color.

### Neutral

- **Cream / Espresso** (`background`, `foreground` and dark overrides): page ground and main ink.
- **Raised Surface** (`card`, `dark-card`): cards and panels; popovers inherit the same surface.
- **Warm Secondary** (`secondary`, `dark-secondary`): muted regions and neutral status pills; muted backgrounds inherit this role.
- **Quiet Ink** (`muted-foreground`, `dark-muted-foreground`): help, descriptions and timestamps.
- **Warm Divider / Field Edge** (`border`, `input` and dark overrides): content grouping and stronger interactive boundaries.
- **Sidebar Ground / Highlight** (`sidebar`, `sidebar-accent` and dark overrides): navigation shell and active or hover treatment.

**The Accent Separation Rule.** Use primary for interactive text and filled actions. Decorative orange belongs to the thin accent stripe; it is not a substitute for the contrast-adjusted primary.

## Typography

**Headline Font:** Young Serif, self-hosted at `/fonts/YoungSerif-Regular.woff2` with `font-display: swap`.
**Body Font:** Avenir Next, Segoe UI, system-ui, sans-serif.
**Technical Font:** SFMono-Regular, Consolas, Liberation Mono, monospace.

The shared sans stack keeps headings and controls contemporary. Hierarchy comes from scale, weight and space rather than decorative type. Monospace is reserved for technical codes and reviewer simulation keywords; money uses tabular numerals within the sans family.

### Hierarchy

- **Headline:** Young Serif for h1/h2, workspace headings, and card titles; the fluid frontmatter headline role is used for page titles, with tight tracking and compact leading.
- **Title:** compact section titles use the title role; receipt titles can use bold weight.
- **Body:** body copy and prompts use the normal role. Prompt entry uses more open leading (1.7).
- **Body Small:** help, metadata, events and receipt labels use the smaller body role. Detailed receipt arithmetic uses smaller text (0.75rem / 1rem).
- **Label:** controls use medium weight; form labels and compact section labels commonly use semibold.
- **Status:** plain sentence-case pills use the dedicated status role, without stamp or terminal treatment.

**The Exact Money Rule.** Keep all costs static and tabular. Use stronger weight for the final charge; decoration must never obscure money or status.

## Layout

The workspace is centered, full width up to 88rem, with fluid padding (`clamp(1rem, 3vw, 3rem)`). Headings wrap with a 1.5rem gap. The heading stripe is 7rem wide and 0.25rem high, leaving 1.75rem above the text; it is a compact identity accent, not a banner.

Spacing follows the frontmatter scale, principally 1rem, 1.5rem and 2rem. Form sections use 1.75rem vertical separation. Panel padding grows from 1.25rem to 2rem at the small breakpoint (40rem). History records have 2rem between cards; card content uses 1.5rem padding and a 1.75rem grid gap.

At 64rem, the generation form becomes a flexible column plus a 20rem estimate column; the estimate stays 1.5rem below the viewport top while scrolling. History content becomes two columns in a 0.8:1.2 proportion, with a 12rem minimum image column. Receipt and event detail also split into two columns. Below that width these regions stack, with zero-minimum content widths and wrapping text. The navigation shell changes to a mobile sheet below 48rem; desktop navigation can collapse to icons.

## Elevation & Depth

Depth comes mainly from warm surface changes and thin borders. Workspace form, estimate, generation and receipt containers have no ambient card shadow. Existing shadcn outline buttons and inputs retain a small shadow; focus rings establish interaction rather than elevation.

### Shadow Vocabulary

- **Control:** `0 1px 2px 0 rgb(0 0 0 / 0.05)` is the installed Tailwind extra-small shadow on outline buttons and inputs.
- **Selected Option:** `inset 0 0 0 1px var(--teal)` reinforces the checked radio option alongside a teal border and tinted surface.

**The Quiet Surface Rule.** Use warm surface tones and thin borders to separate content. Keep the workspace cards flat and reserve shadows for the existing control and shell treatments.

## Shapes

Large panels share softly rounded corners through the base radius. Controls use the derived medium radius; image frames and option rows use the small radius. Status and short context badges alone use fully rounded pill silhouettes. Borders are generally one pixel. Current-generation emphasis uses a two-pixel primary outline with a four-pixel offset.

## Components

### Buttons

Modern compact controls, with explicit text labels. Primary actions pair semantic primary fill and foreground; the main submit button spans its panel and uses the large size (2.5rem high, 1.5rem horizontal padding). Standard buttons use frontmatter dimensions; small buttons are 2rem high with 0.75rem horizontal padding.

Outline buttons support secondary actions and reviewer simulation keywords. Ghost buttons disclose details. Link buttons disclose prompts; workspace links are semibold, underlined and use a five-pixel underline offset. Primary hover reduces fill opacity to 90%; outline and ghost hover use accent colors. Focus uses the ring color, and disabled controls reduce opacity and block pointer interaction.

### Chips

Status pills use explicit queued, processing, succeeded or failed text, plus the local confirming label while submission is unconfirmed. Processing uses teal on the accent surface; succeeded uses accent ink; failed uses destructive ink on the neutral pill. Reviewer simulation chips are small outline buttons with monospace keywords, not status indicators.

### Cards / Containers

Cards pair the card surface with a warm border and large radius. The inner receipt uses the page background for tonal contrast. Card headers have a lower divider; receipt sections and final charge use simple horizontal rules. Avoid decorative paper, cutouts or offset shadows.

### Inputs / Fields

The prompt is a resizable seven-row textarea with generous padding (0.9rem), page-background fill, a visible input border and large radius. URL fields use the existing compact input with a medium radius and stronger field border. Radio options are bordered rows with native checked controls; selection adds the accent surface and teal outline. Preserve visible labels, help text, error association, invalid styling and focus feedback.

### Navigation

The existing rounded sidebar uses warm sidebar tones, line SVG icons and compact text. Active and hovered rows use the sidebar accent; the active row has medium-weight text. Desktop collapse retains icons and tooltips; mobile uses the existing accessible sheet. Workspace cross-links stay underlined and primary-colored.

### Generation Detail

Image frames clip to small rounded corners, preserve image proportions and cap image height at 24rem. Unavailable and pending images have explicit text fallbacks. Prompts clamp to two lines until expanded; every prompt exposes a keyboard-operable expansion control.

Receipt and event details use a separate collapsible area. Receipt arithmetic wraps, uses tabular numerals and ends with a bold charge. The event list uses a thin left rule, readable timestamps and outcomes; after 20 entries, native disclosure reveals the remainder. Empty-event copy acknowledges polling. The visual component accepts supplied events; backend event integration remains deferred to spec004 and is not a design-system guarantee.

### Motion

Only decorative image reveal and a processing accent move. Image reveal lasts 650ms with `cubic-bezier(0.16, 1, 0.3, 1)` and fades from partial opacity while removing blur. The decorative teal line loops over 2.5s with linear easing. Both are disabled for reduced motion; costs and status wording remain static. Global reduced-motion rules also disable transitions, animation and smooth scrolling.

## Do's and Don'ts

### Do:

- Do use semantic theme variables so surfaces, text, controls and focus treatments adapt together.
- Do use the orange/olive/teal stripe as a thin accent with generous space before the heading.
- Do keep status labels explicit and money static, tabular and readable in both themes.
- Do preserve keyboard focus, associated field labels, error text and reduced-motion behavior.
- Do allow long prompts, receipts and event text to wrap at phone width.

### Don't:

- Don't use decorative orange in place of the accessible primary for small interactive text.
- Don't turn the palette into retro costume, physical-material metaphors, mustard or manila surfaces.
- Don't add mascots or Loki, TVA or Miss Minutes references or look-alikes.
- Don't animate charges or depend on color alone to communicate status.
- Don't replace modern rounded components with ornamental receipt edges, stamps or terminal styling.

### Credits

Credits uses the existing workspace heading, flat warm panels and semantic theme colors. Available balance and held funds use static tabular numbers. Fixed $5, $10 and $25 actions share one purchase token; successful purchases disable the buttons until the user starts another purchase. History lists signed entries newest first, with 20 per page and explicit pagination. Generate shows insufficient-credit errors beside the submit action and links to Credits. The sidebar exposes Credits alongside Generate and History.
