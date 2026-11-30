<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import EventLog from '@/components/history/EventLog.vue';
import GenerationImage from '@/components/history/GenerationImage.vue';
import RangeScale from '@/components/history/RangeScale.vue';
import ReceiptCard from '@/components/history/ReceiptCard.vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import ScanlineShimmer from '@/components/vuebits/ScanlineShimmer.vue';
import { localTime, useGenerationUi } from '@/composables/useGenerationUi';
import type { GenerationRecord } from '@/types/generation';
const props = defineProps<{
    generation: GenerationRecord;
    highlight: boolean;
}>();
const statusChanged = ref(false);
watch(
    () => props.generation.status,
    () => {
        statusChanged.value = true;
    },
);
const expanded = ref(false);
const { reduced } = useGenerationUi();
</script>
<template>
    <article
        :id="`generation-${generation.id}`"
        class="generation-card"
        tabindex="-1"
        :aria-current="highlight ? 'true' : undefined"
        :aria-labelledby="`case-title-${generation.id}`"
    >
        <header
            class="generation-header flex flex-wrap items-center justify-between gap-3"
        >
            <h2 :id="`case-title-${generation.id}`" class="font-semibold">
                Generation {{ generation.short_id }}
                <span
                    v-if="highlight"
                    class="ml-2 rounded-full bg-accent px-2 py-1 text-xs text-accent-foreground"
                    >New</span
                >
            </h2>
            <time
                :datetime="generation.created_at"
                :title="new Date(generation.created_at).toUTCString()"
                class="text-sm text-muted-foreground"
            >
                {{ localTime(generation.created_at)
                }}<span class="sr-only">
                    · {{ new Date(generation.created_at).toUTCString() }}</span
                >
            </time>
        </header>
        <div class="generation-content">
            <div
                class="relative isolate min-w-0 space-y-5 overflow-hidden rounded-lg"
            >
                <ScanlineShimmer
                    v-if="generation.status === 'processing' && !reduced"
                />
                <div>
                    <span
                        :key="generation.status"
                        class="status-pill"
                        :class="{ 'status-changed': statusChanged }"
                        :data-status="generation.status"
                        >{{ generation.label }}</span
                    >
                    <p
                        v-if="generation.status === 'submitting'"
                        class="mt-3 text-sm"
                    >
                        Pixelforge has not confirmed this request yet. You are
                        not charged unless it succeeds.
                    </p>
                </div>
                <GenerationImage :generation="generation" />
            </div>
            <div class="min-w-0">
                <h3 class="mb-2 text-sm font-semibold">Prompt</h3>
                <p
                    :id="`prompt-${generation.id}`"
                    class="break-words whitespace-pre-wrap"
                    :class="{ 'line-clamp-2': !expanded }"
                >
                    {{ generation.prompt }}
                </p>
                <Button
                    type="button"
                    size="sm"
                    variant="link"
                    class="px-0"
                    :aria-expanded="expanded"
                    :aria-controls="`prompt-${generation.id}`"
                    @click="expanded = !expanded"
                    >{{
                        expanded ? 'Collapse prompt' : 'Read full prompt'
                    }}</Button
                >
                <p class="mt-4 text-sm text-muted-foreground">
                    {{ generation.size }} · {{ generation.quality }} ·
                    {{ generation.reference_count }} references
                </p>
                <div class="mt-5 border-y border-solid py-4">
                    <p class="money tabular">
                        Estimated {{ generation.estimate.min }} -
                        {{ generation.estimate.max }}
                    </p>
                    <p
                        v-if="generation.charge"
                        class="mt-2 money font-bold tabular"
                    >
                        Charged {{ generation.charge.formatted }}
                    </p>
                    <RangeScale :generation="generation" />
                </div>
                <div v-if="generation.error" class="mt-4 space-y-2 text-sm">
                    <p class="font-mono text-destructive">
                        {{ generation.error.code }}
                    </p>
                    <p>{{ generation.error.message }}</p>
                    <p class="font-semibold">
                        Not charged. You can retry this request.
                    </p>
                </div>
                <Link
                    v-if="generation.is_final"
                    :href="`/generate?retry=${generation.id}`"
                    class="workspace-link mt-5 inline-block"
                    >Retry</Link
                >
            </div>
        </div>
        <Collapsible class="border-t px-5 py-4 sm:px-6">
            <CollapsibleTrigger as-child>
                <Button variant="ghost" class="-ml-3">{{
                    generation.status === 'succeeded'
                        ? 'Receipt and event log'
                        : 'Event log'
                }}</Button>
            </CollapsibleTrigger>
            <CollapsibleContent>
                <div class="grid gap-6 pt-4 lg:grid-cols-2">
                    <ReceiptCard
                        v-if="
                            generation.status === 'succeeded' &&
                            generation.charge
                        "
                        :receipt="generation.receipt"
                        :charged="generation.charge.formatted"
                    />
                    <EventLog :events="generation.events" />
                </div>
            </CollapsibleContent>
        </Collapsible>
    </article>
</template>
