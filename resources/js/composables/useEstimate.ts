import { onBeforeUnmount, ref, watch } from 'vue';
import type {
    EstimateRange,
    EstimateState,
    GenerationInput,
} from '@/types/generation';

function isEstimate(value: unknown): value is EstimateRange {
    if (
        typeof value !== 'object' ||
        value === null ||
        !('min' in value) ||
        !('max' in value)
    )
        return false;
    return [value.min, value.max].every(
        (bound) =>
            typeof bound === 'object' &&
            bound !== null &&
            'charge' in bound &&
            typeof bound.charge === 'string',
    );
}

export function useEstimate(input: GenerationInput) {
    const state = ref<EstimateState>({ kind: 'idle' });
    let timer: ReturnType<typeof setTimeout> | undefined;
    let controller: AbortController | undefined;
    let revision = 0;
    watch(
        () => [
            input.prompt,
            input.size,
            input.quality,
            ...input.reference_images,
        ],
        () => {
            const current = ++revision;
            clearTimeout(timer);
            controller?.abort();
            if (!input.prompt.trim()) {
                state.value = { kind: 'idle' };
                return;
            }
            state.value = { kind: 'loading' };
            timer = setTimeout(async () => {
                const request = new AbortController();
                controller = request;
                try {
                    const csrf =
                        document.cookie
                            .split('; ')
                            .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
                            ?.slice(11) ?? '';
                    const response = await fetch('/estimate', {
                        method: 'POST',
                        signal: request.signal,
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-XSRF-TOKEN': decodeURIComponent(csrf),
                        },
                        body: JSON.stringify({
                            prompt: input.prompt,
                            size: input.size,
                            quality: input.quality,
                            reference_images: input.reference_images.filter(
                                (url) => url.trim() !== '',
                            ),
                        }),
                    });
                    if (!response.ok) throw new Error('Estimate unavailable');
                    const range: unknown = await response.json();
                    if (!isEstimate(range)) throw new Error('Invalid estimate');
                    if (current === revision)
                        state.value = { kind: 'ready', range };
                } catch {
                    if (current === revision && !request.signal.aborted)
                        state.value = { kind: 'error' };
                }
            }, 400);
        },
        { immediate: true },
    );
    onBeforeUnmount(() => {
        ++revision;
        clearTimeout(timer);
        controller?.abort();
    });
    return state;
}
