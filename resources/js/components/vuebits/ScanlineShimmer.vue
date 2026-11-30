<!-- Adapted from Vue Bits ShinyText registry, David Haz, MIT + Commons Clause.
     https://vue-bits.dev/r/ShinyText.json. Decorative scanline only; text stays static. -->
<template><div aria-hidden="true" class="scanline-shimmer" /></template>
<style scoped>
.scanline-shimmer {
    height: 0.4rem;
    background: linear-gradient(
        90deg,
        transparent 30%,
        var(--teal) 50%,
        transparent 70%
    );
    background-size: 200% 100%;
    animation: scanline 2.5s linear infinite;
}
@keyframes scanline {
    from {
        background-position: 200% 0;
    }
    to {
        background-position: -200% 0;
    }
}
@media (prefers-reduced-motion: reduce) {
    .scanline-shimmer {
        animation: none;
        display: none;
    }
}
</style>
