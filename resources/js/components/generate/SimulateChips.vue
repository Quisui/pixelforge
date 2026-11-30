<script setup lang="ts">
import { Button } from '@/components/ui/button';
defineProps<{ keywords: string[] }>();
const model = defineModel<string>({ required: true });
function append(keyword: string) {
    if (!model.value.includes(keyword))
        model.value += `${model.value && !/\s$/.test(model.value) ? ' ' : ''}${keyword}`;
}
</script>
<template>
    <fieldset class="border-t border-solid pt-5">
        <legend class="pt-5 text-sm font-semibold">
            Simulate · reviewer controls
        </legend>
        <div class="mt-2 flex flex-wrap gap-2">
            <Button
                v-for="keyword in keywords"
                :key="keyword"
                type="button"
                size="sm"
                variant="outline"
                class="font-mono"
                @click="append(keyword)"
                >{{ keyword }}</Button
            >
        </div>
    </fieldset>
</template>
