<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <rect
            x="4"
            y="23"
            width="24"
            height="5"
            rx="0.5"
            fill="var(--primary)"
        />
        <rect
            x="4"
            y="30"
            width="24"
            height="5"
            rx="0.5"
            fill="var(--border)"
        />
        <rect x="4" y="16" width="18" height="5" rx="0.5" fill="var(--teal)" />
        <path
            d="m29 3 2.5 7.5L39 13l-7.5 2.5L29 23l-2.5-7.5L19 13l7.5-2.5Z"
            fill="currentColor"
        />
    </svg>
</template>
