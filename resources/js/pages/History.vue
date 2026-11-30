<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import GenerationCard from '@/components/history/GenerationCard.vue';
import { useGenerationPolling } from '@/composables/useGenerationPolling';
import { useGenerationUi } from '@/composables/useGenerationUi';
import type { GenerationPage } from '@/types/generation';
defineOptions({
    layout: { breadcrumbs: [{ title: 'History', href: '/history' }] },
});
const props = defineProps<{
    generations: GenerationPage;
    highlight: string | null;
}>();
const rows = computed(() => props.generations.data);
const { announcement } = useGenerationUi(rows);
const { connectionLost } = useGenerationPolling(rows);
onMounted(() => {
    if (props.highlight)
        document.getElementById(`generation-${props.highlight}`)?.focus();
});
</script>
<template>
    <Head title="History" />
    <div class="workspace-page">
        <header class="workspace-heading">
            <div>
                <h1>Your generations</h1>
                <p>Every image, its status, and exactly what you paid.</p>
            </div>
            <Link href="/generate" class="workspace-link">New generation</Link>
        </header>
        <p class="sr-only" aria-live="polite" role="status">
            {{ announcement }}
        </p>
        <p
            v-if="connectionLost"
            class="mb-4 border border-solid p-3 text-sm"
            role="status"
        >
            Connection lost, retrying
        </p>
        <section v-if="!generations.data.length" class="empty-history">
            <h2 class="text-xl font-semibold">No records yet.</h2>
            <p class="mt-3">Your first image starts with a prompt.</p>
            <Link href="/generate" class="workspace-link mt-6 inline-block"
                >Go to Generate</Link
            >
        </section>
        <div v-else class="space-y-8">
            <GenerationCard
                v-for="generation in generations.data"
                :key="generation.id"
                :generation="generation"
                :highlight="highlight === generation.id"
            />
        </div>
        <nav
            v-if="generations.links.prev || generations.links.next"
            aria-label="History pages"
            class="mt-8 flex justify-between gap-5"
        >
            <Link
                v-if="generations.links.prev"
                :href="generations.links.prev"
                class="workspace-link"
                >Newer</Link
            ><span v-else />
            <Link
                v-if="generations.links.next"
                :href="generations.links.next"
                class="workspace-link"
                >Older</Link
            >
        </nav>
    </div>
</template>
