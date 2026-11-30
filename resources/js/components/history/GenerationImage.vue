<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ImageReveal from '@/components/vuebits/ImageReveal.vue';
import { useGenerationUi } from '@/composables/useGenerationUi';
import type { GenerationRecord } from '@/types/generation';
const props = defineProps<{ generation: GenerationRecord }>();
const { reduced } = useGenerationUi();
const failed = ref(false);
const reveal = ref(false);
const src = computed(() => props.generation.image.url);
watch(src, () => {
    failed.value = false;
});
watch(
    () => props.generation.image.kind,
    (kind, previous) => {
        if (kind === 'stored' && previous !== 'stored') reveal.value = true;
    },
);
const alt = computed(
    () => `Generated image: ${props.generation.prompt.slice(0, 80)}`,
);
</script>
<template>
    <figure class="generation-image">
        <template v-if="src && !failed">
            <ImageReveal v-if="reveal && !reduced"
                ><img
                    :src="src"
                    :alt="alt"
                    loading="lazy"
                    class="w-full object-contain"
                    @error="failed = true"
            /></ImageReveal>
            <img
                v-else
                :src="src"
                :alt="alt"
                loading="lazy"
                class="w-full object-contain"
                @error="failed = true"
            />
        </template>
        <figcaption v-else class="px-5 py-12 text-center text-sm">
            <template v-if="failed">Image could not be loaded.</template>
            <template v-else-if="generation.image.kind === 'expired'"
                >Image expired<span class="mt-2 block"
                    >The provider link expired or is unavailable, and no stored
                    copy is available.</span
                ></template
            >
            <template v-else>{{
                generation.status === 'failed'
                    ? 'No image generated.'
                    : 'Image will appear here when ready.'
            }}</template>
        </figcaption>
    </figure>
</template>
