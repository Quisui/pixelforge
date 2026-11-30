import { useMediaQuery } from '@vueuse/core';
import { ref, watch, type Ref } from 'vue';
import type { GenerationRecord } from '@/types/generation';

export function localTime(iso: string): string {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(iso));
}

export function hasNonFinal(rows: GenerationRecord[]): boolean {
    return rows.some((row) => !row.is_final);
}

export function statusTransitions(
    previous: Map<string, string>,
    rows: GenerationRecord[],
): string[] {
    return rows
        .filter(
            (row) =>
                previous.has(row.id) && previous.get(row.id) !== row.status,
        )
        .map((row) => `Generation ${row.short_id}: ${row.label}`);
}

export function useGenerationUi(rows?: Ref<GenerationRecord[]>) {
    const reduced = useMediaQuery('(prefers-reduced-motion: reduce)');
    const announcement = ref('');
    if (rows) {
        let previous = new Map(rows.value.map((row) => [row.id, row.status]));
        watch(rows, (current) => {
            announcement.value = statusTransitions(previous, current).join(
                '. ',
            );
            previous = new Map(current.map((row) => [row.id, row.status]));
        });
    }
    return { reduced, announcement };
}
