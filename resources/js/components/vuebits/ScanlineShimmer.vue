<!-- Adapted from Vue Bits ShinyText registry, David Haz, MIT + Commons Clause.
     https://vue-bits.dev/r/ShinyText.json. Decorative processing beam only; text stays static. -->
<template><div aria-hidden="true" class="scan-beam" /></template>
<style scoped>
.scan-beam {
    position: absolute;
    z-index: 1;
    inset: 0 auto 0 0;
    width: 35%;
    pointer-events: none;
    background: linear-gradient(
        90deg,
        transparent,
        color-mix(in srgb, var(--teal) 12%, transparent),
        transparent
    );
    animation: scan-beam 2.5s linear infinite;
}
@keyframes scan-beam {
    from {
        transform: translateX(-100%);
    }
    to {
        transform: translateX(300%);
    }
}
@media (prefers-reduced-motion: reduce),
    (prefers-contrast: more),
    (forced-colors: active) {
    .scan-beam {
        animation: none;
        display: none;
    }
}
</style>
