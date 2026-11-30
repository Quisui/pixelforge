<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useHudSound } from '@/composables/useHudSound';
import { localTime } from '@/composables/useGenerationUi';

import { index as creditsIndex, purchase } from '@/routes/credits';
defineOptions({
    layout: { breadcrumbs: [{ title: 'Credits', href: creditsIndex() }] },
});
const props = defineProps<{
    balance_cents: number;
    held_cents: number;
    packs: { value: number; cents: number; label: string }[];
    purchase_token: string;
    entries: {
        data: {
            id: number;
            kind: 'topup' | 'hold' | 'release' | 'charge';
            cents: number;
            generation_id: string | null;
            created_at: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
const form = useForm({ pack: 10, token: props.purchase_token });
const purchased = ref(false);
const { play } = useHudSound();
function buy(pack: number) {
    form.pack = pack;
    form.post(purchase.url(), {
        preserveScroll: true,
        onSuccess: () => {
            purchased.value = true;
            play('credits');
        },
    });
}
function money(cents: number): string {
    const digits = String(Math.abs(cents)).padStart(3, '0');
    return `${cents < 0 ? '-' : ''}$${digits.slice(0, -2)}.${digits.slice(-2)}`;
}
const labels = {
    topup: 'Credits added',
    hold: 'Generation hold',
    release: 'Hold released',
    charge: 'Generation charge',
};
</script>
<template>
    <Head title="Credits" />
    <div class="workspace-page">
        <header class="workspace-heading">
            <div>
                <h1>Your credits</h1>
                <p>Available to create. Every cent accounted for.</p>
            </div>
            <Link href="/generate" class="workspace-link"
                >Generate an image</Link
            >
        </header>
        <section
            aria-labelledby="balance-title"
            class="hud-panel p-5 sm:p-8"
            :class="{ 'balance-added': purchased }"
        >
            <h2 id="balance-title" class="text-lg">Available balance</h2>
            <p class="mt-3 money text-4xl font-semibold tabular-nums">
                {{ money(balance_cents) }}
            </p>
            <p class="mt-3 text-sm text-muted-foreground">
                <span class="money">{{ money(held_cents) }}</span> held for
                generations in progress. Holds are already deducted from your
                available balance.
            </p>
        </section>
        <section aria-labelledby="buy-title" class="hud-panel my-8 p-5 sm:p-8">
            <h2 id="buy-title" class="text-xl">Buy credits</h2>
            <p class="mt-2 text-sm text-muted-foreground">
                Demo purchases add credits instantly. No payment or card details
                required.
            </p>
            <div class="mt-5 flex flex-wrap gap-3">
                <Button
                    v-for="pack in packs"
                    :key="pack.value"
                    variant="outline"
                    class="money"
                    :disabled="form.processing || purchased"
                    @click="buy(pack.value)"
                >
                    {{
                        form.processing && form.pack === pack.value
                            ? 'Adding credits…'
                            : `Buy ${pack.label}`
                    }}
                </Button>
            </div>
            <InputError
                :message="form.errors.pack || form.errors.token"
                class="mt-3"
            />
            <p v-if="purchased" role="status" class="mt-4 text-sm">
                Credits added.
                <Link :href="creditsIndex()" class="workspace-link"
                    >Make another purchase</Link
                >
            </p>
        </section>
        <section aria-labelledby="ledger-title">
            <h2 id="ledger-title" class="mb-5 text-xl">Credit history</h2>
            <p
                v-if="!entries.data.length"
                class="hud-panel p-5 text-muted-foreground"
            >
                No credit activity yet. Choose a pack to start creating.
            </p>
            <ol v-else class="hud-panel divide-y px-5 sm:px-8">
                <li
                    v-for="entry in entries.data"
                    :key="entry.id"
                    class="flex flex-wrap items-center justify-between gap-4 py-5"
                >
                    <div class="min-w-0">
                        <p class="font-medium">{{ labels[entry.kind] }}</p>
                        <time
                            :datetime="entry.created_at"
                            class="text-sm text-muted-foreground"
                            >{{ localTime(entry.created_at) }}</time
                        >
                        <p
                            v-if="entry.generation_id"
                            class="mt-1 text-xs break-all text-muted-foreground"
                        >
                            Generation {{ entry.generation_id }}
                        </p>
                    </div>
                    <p class="money font-semibold tabular-nums">
                        {{ entry.cents > 0 ? '+' : '' }}{{ money(entry.cents) }}
                    </p>
                </li>
            </ol>
            <nav
                v-if="entries.prev_page_url || entries.next_page_url"
                aria-label="Credit history pages"
                class="mt-6 flex justify-between gap-5"
            >
                <Link
                    v-if="entries.prev_page_url"
                    :href="entries.prev_page_url"
                    class="workspace-link"
                    >Newer</Link
                ><span v-else />
                <Link
                    v-if="entries.next_page_url"
                    :href="entries.next_page_url"
                    class="workspace-link"
                    >Older</Link
                >
            </nav>
        </section>
    </div>
</template>
