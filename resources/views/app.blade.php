<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Match the theme before the stylesheet loads. CSP permits inline styles without a nonce. --}}
        <style>
            html {
                background-color: #ffffff;
            }

            html.dark {
                background-color: #0a0a0a;
            }
        </style>

        <link rel="preload" href="/fonts/ShareTechMono-Regular.woff2" as="font" type="font/woff2" crossorigin>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">


        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ str($page['component'])->afterLast('/')->headline() }} - {{ config('app.name', 'Pixelforge') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
<!-- Direction contract v4 — Pixelforge "Modern HUD" (owner steer 2026-11-30; replaces retro-warm modern and Retro HUD v3). First body comment in resources/views/app.blade.php.
THESIS: A modern, clean console in the visual language of the Pixelforge/PromptEdit site, with a holographic HUD layer that makes status and exact cost feel alive — never retro costume.
OWN-WORLD: Base = their site: near-black #0a0a0a ground, white #fafafa text, #262626 borders, 8px radius, system sans for body and headings (no webfont download). HUD layer: teal/cyan glow accents #2eb88a / #2a9d90 and blue #2662d9 (primary actions, focus rings, status lights, thin glowing hairlines on panel edges, subtle grid/noise-free glass). NO orange, peach, rust or yellow anywhere. Mono (Share Tech Mono, self-hosted) ONLY for small readouts/labels/IDs, never big headings. No scanline overlay. Light mode: white ground, #0a0a0a text, same teal/blue accents, no glow.
MOTION (original, playful, smooth; all disabled under prefers-reduced-motion): panels flicker-in like a hologram on mount (opacity/blur step, ≤400ms); page headings type in once; a scan beam sweeps across a card while its generation is processing; status dots pulse for in-flight states; the image 'materializes' (blur/clip reveal) on success — reuse/restyle the existing Vue Bits accents. MONEY RULE: amounts never animate, never glow; plain high-contrast tabular numerals.
STORY: write prompt → live price readout → submit → watch status lights → read exact receipt.
FIRST VIEWPORT: Generate = two-column console (form left, estimate readout right); History = stacked glass cards; Credits = balance readout + 3 packs + ledger.
FORM: Concept roll ac3ec9bb, overridden by owner steer 2026-11-30. Modern HUD (owner steer, referenced the Pixelforge site + a retro-futurist hologram UI). Original: no Marvel/TVA/E.D.I.T.H./Stark/Miss Minutes names, logos, characters or look-alikes.
FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, and DESIGN.md
-->

        <x-inertia::app />
    </body>
</html>
