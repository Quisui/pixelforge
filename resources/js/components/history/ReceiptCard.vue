<script setup lang="ts">
import type { Receipt } from '@/types/generation';
defineProps<{ receipt: Receipt | null; charged: string }>();
</script>
<template>
    <section class="min-w-0" aria-label="Itemised receipt">
        <h3 class="mb-4 text-lg font-bold">Receipt</h3>
        <p v-if="!receipt" class="mb-4 text-sm">
            Itemised receipt unavailable.
        </p>
        <template v-else>
            <p class="mb-4 text-xs">Your prices per 1 million tokens.</p>
            <dl class="space-y-4 text-sm">
                <div v-for="line in receipt.lines" :key="line.label">
                    <dt>{{ line.label }}</dt>
                    <dd class="mt-1 money text-sm break-words tabular">
                        {{ line.tokens }} tokens<template v-if="line.rate">
                            × {{ line.rate }} / 1M<br />=
                            {{ line.amount }}</template
                        >
                    </dd>
                </div>
            </dl>
            <div
                v-if="receipt.subtotal"
                class="mt-5 money space-y-3 border-t border-solid pt-4 text-sm tabular"
            >
                <p class="flex flex-wrap justify-between gap-1">
                    <span>Subtotal</span><span>{{ receipt.subtotal }}</span>
                </p>
                <p>
                    Rounded up to the cent
                    <span class="mt-1 block">+ {{ receipt.rounding }}</span>
                </p>
            </div>
            <p v-else class="mt-4 text-xs">
                Itemised prices unavailable. The stored charge below is final.
            </p>
        </template>
        <p class="mt-5 money border-t-2 pt-3 text-base font-bold tabular">
            Charged {{ charged }}
        </p>
    </section>
</template>
