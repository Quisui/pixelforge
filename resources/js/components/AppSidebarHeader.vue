<script setup lang="ts">
import { Volume2, VolumeX } from '@lucide/vue';
import { watchEffect } from 'vue';
import { Button } from '@/components/ui/button';
import { useHudSound } from '@/composables/useHudSound';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
const { enabled, blocked, toggle } = useHudSound();
watchEffect(() => {
    if (typeof document !== 'undefined') {
        document.documentElement.dataset.hudMotion = blocked.value
            ? 'off'
            : 'on';
    }
});
</script>

<template>
    <header
        class="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/70 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4"
    >
        <div class="flex items-center gap-2">
            <SidebarTrigger class="-ml-1" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </template>
        </div>
        <Button
            type="button"
            variant="ghost"
            size="sm"
            class="ml-auto"
            :aria-pressed="enabled"
            :disabled="blocked"
            :title="
                blocked
                    ? 'Sound disabled by reduced motion or Save-Data'
                    : 'Toggle UI sounds'
            "
            @click="toggle"
        >
            <component :is="enabled ? Volume2 : VolumeX" aria-hidden="true" />
            Sound
        </Button>
    </header>
</template>
