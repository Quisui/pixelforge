<script setup lang="ts">
import { localTime } from '@/composables/useGenerationUi';
import type { EventRow } from '@/types/generation';
defineProps<{ events: EventRow[] }>();
</script>
<template>
    <section class="min-w-0" aria-label="Event log">
        <h3 class="mb-2 font-semibold">Event log</h3>
        <p v-if="!events.length" class="text-sm text-muted-foreground">
            No events received. Status is also checked by polling.
        </p>
        <ol v-else class="event-list space-y-3 border-l pl-4 text-sm">
            <li v-for="(event, index) in events.slice(0, 20)" :key="index">
                <time
                    :datetime="event.first_received_at"
                    :title="new Date(event.first_received_at).toUTCString()"
                    >{{ localTime(event.first_received_at)
                    }}<span class="sr-only">
                        ·
                        {{
                            new Date(event.first_received_at).toUTCString()
                        }}</span
                    ></time
                >
                · {{ event.type }} · {{ event.outcome_label
                }}<span v-if="event.source === 'poll'">
                    · recovered by polling</span
                ><span v-if="event.deliveries > 1">
                    · delivered {{ event.deliveries }} times</span
                >
            </li>
        </ol>
        <details v-if="events.length > 20" class="mt-3">
            <summary class="cursor-pointer underline underline-offset-4">
                Show all {{ events.length }} events
            </summary>
            <ol
                start="21"
                class="event-list mt-3 space-y-3 border-l pl-4 text-sm"
            >
                <li v-for="(event, index) in events.slice(20)" :key="index">
                    <time
                        :datetime="event.first_received_at"
                        :title="new Date(event.first_received_at).toUTCString()"
                        >{{ localTime(event.first_received_at)
                        }}<span class="sr-only">
                            ·
                            {{
                                new Date(event.first_received_at).toUTCString()
                            }}</span
                        ></time
                    >
                    · {{ event.type }} · {{ event.outcome_label
                    }}<span v-if="event.source === 'poll'">
                        · recovered by polling</span
                    ><span v-if="event.deliveries > 1">
                        · delivered {{ event.deliveries }} times</span
                    >
                </li>
            </ol>
        </details>
    </section>
</template>
