<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{ iso: string }>();
const local = computed(() =>
    new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(props.iso)),
);
const utc = computed(() => new Date(props.iso).toUTCString());
</script>
<template>
    <time :datetime="iso" :title="utc"
        >{{ local }}<span class="sr-only"> · {{ utc }}</span></time
    >
</template>
