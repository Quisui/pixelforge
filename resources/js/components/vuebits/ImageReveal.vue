<!-- Adapted from Vue Bits FadeContent registry, David Haz, MIT + Commons Clause.
     https://vue-bits.dev/r/FadeContent.json. CSS focus reveal replaces GSAP; no dependency. -->
<template>
    <div class="image-reveal"><slot /></div>
</template>
<style scoped>
.image-reveal {
    animation: image-reveal 650ms cubic-bezier(0.16, 1, 0.3, 1) both;
}
@keyframes image-reveal {
    from {
        opacity: 0.3;
        filter: blur(8px);
        clip-path: inset(0 0 100% 0);
    }
    to {
        opacity: 1;
        filter: blur(0);
        clip-path: inset(0);
    }
}
@media (prefers-reduced-motion: reduce),
    (prefers-contrast: more),
    (forced-colors: active) {
    .image-reveal {
        animation: none;
    }
}
</style>
