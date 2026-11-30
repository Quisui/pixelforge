<script setup lang="ts">
import type { EstimateState } from '@/types/generation';
defineProps<{ state: EstimateState }>();
</script>
<template>
    <section class="space-y-4" aria-label="Price estimate">
        <h2 class="mb-5 text-lg font-semibold">Price estimate</h2>
        <p v-if="state.kind === 'idle'">
            Estimate appears when you type a prompt.
        </p>
        <p v-else-if="state.kind === 'loading'">Checking price…</p>
        <p v-else-if="state.kind === 'error'">
            Estimate unavailable. You can still submit; the price is checked
            again on submit.
        </p>
        <p v-else class="text-xl font-bold tabular">
            {{ state.range.min.charge }} - {{ state.range.max.charge }}
        </p>
        <p
            class="mt-5 border-t border-solid pt-4 text-sm text-muted-foreground"
        >
            Price checked again on submit. You are charged only if the
            generation succeeds.
        </p>
    </section>
</template>
