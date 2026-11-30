<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick } from 'vue';
import EstimateCard from '@/components/generate/EstimateCard.vue';
import GenerationOptions from '@/components/generate/GenerationOptions.vue';
import PromptField from '@/components/generate/PromptField.vue';
import ReferenceUrls from '@/components/generate/ReferenceUrls.vue';
import SimulateChips from '@/components/generate/SimulateChips.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useHudSound } from '@/composables/useHudSound';
import { useEstimate } from '@/composables/useEstimate';
import { index as creditsIndex } from '@/routes/credits';
import type { GenerationInput } from '@/types/generation';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Generate', href: '/generate' }] },
});
const props = defineProps<{
    defaults: GenerationInput;
    prefill: GenerationInput | null;
    inFlightCount: number;
    maxInFlight: number;
    maxReferences: number;
    isAdmin: boolean;
    simulateKeywords: string[];
}>();
const form = useForm(props.prefill ?? props.defaults);
const estimate = useEstimate(form);
const { play } = useHudSound();
const creditsError = computed(() => {
    const errors: Record<string, string | undefined> = form.errors;
    return errors.credits;
});
function submit() {
    play('submit');
    form.transform((data) => ({
        ...data,
        reference_images: data.reference_images.filter(
            (url) => url.trim() !== '',
        ),
    })).post('/generations', {
        onError: async (errors) => {
            await nextTick();
            const first = Object.keys(errors)[0];
            if (first === 'credits') {
                document.getElementById('credits-error')?.focus();
            } else if (first) {
                document.getElementsByName(first)[0]?.focus();
            }
        },
    });
}
</script>
<template>
    <Head title="Generate" />
    <div class="workspace-page">
        <header class="workspace-heading">
            <div>
                <h1>Generate an image</h1>
                <p>Describe an idea. See the price. Make it yours.</p>
            </div>
            <Link href="/history" class="workspace-link">Open History</Link>
        </header>
        <p v-if="prefill" class="mb-5 border p-4">
            Prefilled from a previous generation. Submitting creates a new one.
        </p>
        <p
            v-if="inFlightCount >= maxInFlight"
            id="inflight-notice"
            class="mb-5 border-2 border-solid p-4"
        >
            You have {{ maxInFlight }} generations in progress. Wait for one to
            finish before submitting another.
        </p>
        <form class="generation-form" @submit.prevent="submit">
            <div class="form-fields space-y-7 p-5 sm:p-8">
                <PromptField
                    v-model="form.prompt"
                    :error="form.errors.prompt"
                />
                <GenerationOptions
                    v-model:size="form.size"
                    v-model:quality="form.quality"
                    :size-error="form.errors.size"
                    :quality-error="form.errors.quality"
                />
                <ReferenceUrls
                    v-model="form.reference_images"
                    :errors="form.errors"
                    :max="maxReferences"
                />
                <SimulateChips
                    v-if="isAdmin"
                    v-model="form.prompt"
                    :keywords="simulateKeywords"
                />
            </div>
            <aside class="estimate-panel space-y-6 p-5 sm:p-8">
                <EstimateCard :state="estimate" />
                <Button
                    type="submit"
                    size="lg"
                    class="w-full"
                    :disabled="form.processing || inFlightCount >= maxInFlight"
                    :aria-describedby="
                        inFlightCount >= maxInFlight
                            ? 'inflight-notice'
                            : 'submit-note'
                    "
                    >{{
                        form.processing ? 'Submitting…' : 'Submit generation'
                    }}</Button
                >
                <p id="submit-note" class="text-sm text-muted-foreground">
                    Follow your image and its final charge in History.
                </p>
                <div
                    v-if="creditsError"
                    role="alert"
                    tabindex="-1"
                    id="credits-error"
                >
                    <InputError :message="creditsError" />
                    <Link
                        :href="creditsIndex()"
                        class="workspace-link mt-2 inline-block"
                        >Buy credits</Link
                    >
                </div>
                <InputError :message="form.errors.prompt" />
            </aside>
        </form>
    </div>
</template>
