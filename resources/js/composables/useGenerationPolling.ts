import { usePoll } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch, type Ref } from 'vue';
import { hasNonFinal } from '@/composables/useGenerationUi';
import type { GenerationRecord } from '@/types/generation';

export function useGenerationPolling(rows: Ref<GenerationRecord[]>) {
    const connectionLost = ref(false);
    const { start, stop } = usePoll(
        3000,
        {
            only: ['generations'],
            onSuccess: () => {
                connectionLost.value = false;
            },
            onError: () => {
                connectionLost.value = true;
            },
            onNetworkError: () => {
                connectionLost.value = true;
            },
        },
        { autoStart: false },
    );
    watch(
        () => hasNonFinal(rows.value),
        (active) => (active ? start() : stop()),
        { immediate: true },
    );
    onBeforeUnmount(stop);
    return { connectionLost };
}
