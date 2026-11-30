<script setup lang="ts">
import type { GenerationRecord } from '@/types/generation';
defineProps<{ generation: GenerationRecord }>();
</script>
<template>
    <div>
        <span class="status-pill" :data-status="generation.status">{{
            generation.label
        }}</span>
        <p v-if="generation.status === 'submitting'" class="mt-3 text-sm">
            Pixelforge has not confirmed this request yet. You are not charged
            unless it succeeds.
        </p>
    </div>
</template>
