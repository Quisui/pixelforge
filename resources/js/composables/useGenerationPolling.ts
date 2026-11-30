import { usePoll } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch, type Ref } from 'vue';
import { useHudSound } from '@/composables/useHudSound';
import { hasNonFinal } from '@/composables/useGenerationUi';
import type { GenerationRecord } from '@/types/generation';

export function useGenerationPolling(rows: Ref<GenerationRecord[]>) {
    const connectionLost = ref(false);
    const { play } = useHudSound();
    let previous = new Map(rows.value.map((row) => [row.id, row.status]));
    const { start, stop } = usePoll(
        3000,
        {
            only: ['generations'],
            onSuccess: () => {
                connectionLost.value = false;
                for (const row of rows.value) {
                    if (
                        previous.has(row.id) &&
                        previous.get(row.id) !== row.status &&
                        (row.status === 'succeeded' || row.status === 'failed')
                    ) {
                        play(row.status);
                    }
                }
                previous = new Map(
                    rows.value.map((row) => [row.id, row.status]),
                );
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
