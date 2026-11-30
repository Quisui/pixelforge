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

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: #F6F1E7;
            }

            html.dark {
                background-color: #1E1714;
            }
        </style>

        <link rel="icon" href="/favicon.svg" type="image/svg+xml">


        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ str($page['component'])->afterLast('/')->headline() }} - {{ config('app.name', 'Pixelforge') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
<!-- Direction contract — Pixelforge (re-roll ac3ec9bb, owner steer). Goes as the first body comment in resources/views/app.blade.php.
THESIS: A modern, calm creative tool with 1970s warmth: every generation's cost and status is plain and exact. Refuses both the generic grey SaaS dashboard and retro costume.
OWN-WORLD: Retro-warm modern. Contemporary layout (clean grid, generous spacing, modern shadcn-vue components) with 70s color only: cream #F6F1E7 ground, espresso #2B211C ink, burnt orange #C8562B primary, olive #6B7A3A and teal #2F6F6B secondary roles, warm greys. No mustard/manila/harvest-gold. Rounded corners, soft 70s supergraphic stripes (orange/olive/teal) as thin accents only (header band, empty states). Dark mode: espresso #1E1714 ground, cream text, same accents lifted for contrast.
STORY: User writes a prompt, sees a live price range, submits, watches status move queued → processing → succeeded/failed, reads an exact receipt.
FIRST VIEWPORT: Generate = two-column: form left (prompt, size, quality, refs, admin-only Simulate chips), live estimate card right; History below as image cards with status pill, estimate vs charge, receipt and event timeline on expand.
FORM: Retro-warm modern (owner steer over roll ac3ec9bb). The concept roll ac3ec9bb was run by the orchestrator and overridden by the owner's steer. No mascot; never Loki/TVA/Miss Minutes or look-alikes.
FINISH: unreviewed and undocumented is unfinished; this build ends with the finish review, the verdict, and DESIGN.md
-->

        <x-inertia::app />
    </body>
</html>
