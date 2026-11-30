<script setup lang="ts">
import { nextTick } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ReferenceUrlRow from '@/components/generate/ReferenceUrlRow.vue';
defineProps<{ errors: Record<string, string | undefined>; max: number }>();
const urls = defineModel<string[]>({ required: true });
async function add() {
    urls.value = [...urls.value, ''];
    await nextTick();
    document.getElementById(`reference-${urls.value.length - 1}`)?.focus();
}
async function remove(index: number) {
    urls.value = urls.value.filter((_, position) => position !== index);
    await nextTick();
    document
        .getElementById(`reference-${Math.min(index, urls.value.length - 1)}`)
        ?.focus();
    if (!urls.value.length) document.getElementById('add-reference')?.focus();
}
</script>
<template>
    <fieldset class="space-y-3">
        <legend class="mb-2 font-semibold">
            Reference images
            <span class="font-normal text-muted-foreground">Optional</span>
        </legend>
        <p class="text-sm text-muted-foreground">
            HTTPS image URLs. References are sent to Pixelforge.
        </p>
        <ReferenceUrlRow
            v-for="(_, index) in urls"
            :key="index"
            v-model="urls[index]"
            :index="index"
            :error="errors[`reference_images.${index}`]"
            @remove="remove(index)"
        />
        <Button
            id="add-reference"
            type="button"
            variant="outline"
            :disabled="urls.length >= max"
            @click="add"
            >Add reference · {{ urls.length }} of {{ max }}</Button
        >
        <InputError :message="errors.reference_images" />
    </fieldset>
</template>
