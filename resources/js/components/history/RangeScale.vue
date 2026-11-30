<script setup lang="ts">
import { computed } from 'vue';
import type { GenerationRecord } from '@/types/generation';
const props = defineProps<{ generation: GenerationRecord }>();
const verdict = computed(
    () =>
        ({
            within: 'Within the estimate',
            below: 'Below the estimate',
            above: 'Above the estimate',
        })[props.generation.marker?.verdict ?? 'within'],
);
</script>
<template>
    <div v-if="generation.marker" class="mt-4 space-y-2 text-sm">
        <p>{{ verdict }}</p>
        <div class="relative mx-1 h-2 border bg-muted" aria-hidden="true">
            <span
                class="absolute -top-1 h-4 w-1 -translate-x-1/2 bg-foreground"
                :style="{
                    left: `calc(${generation.marker.basis_points} * 0.01%)`,
                }"
            />
        </div>
        <div class="flex justify-between tabular" aria-hidden="true">
            <span>{{ generation.estimate.min }}</span
            ><span>{{ generation.estimate.max }}</span>
        </div>
        <p class="sr-only">
            Charged {{ generation.charge?.formatted }},
            {{ verdict.toLowerCase() }} {{ generation.estimate.min }} -
            {{ generation.estimate.max }}.
        </p>
    </div>
</template>
