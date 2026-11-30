<script setup lang="ts">
import { nextTick } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
defineProps<{ errors: Record<string, string | undefined>; max: number }>();
const urls = defineModel<string[]>({ required: true });
// Inline HTTPS literals break vue-tsc's generated constructor checks inside loops.
const referenceInput = {
    pattern: 'https://.*',
    placeholder: 'https://example.com/image.png',
};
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
        <div v-for="(_, index) in urls" :key="index" class="space-y-1">
            <label :for="`reference-${index}`" class="text-sm"
                >Reference {{ index + 1 }}</label
            >
            <div class="flex gap-2">
                <Input
                    :id="`reference-${index}`"
                    v-model="urls[index]"
                    :name="`reference_images.${index}`"
                    type="url"
                    v-bind="referenceInput"
                    :aria-invalid="!!errors[`reference_images.${index}`]"
                    :aria-describedby="`reference-error-${index}`"
                    class="min-w-0"
                />
                <Button
                    type="button"
                    variant="outline"
                    :aria-label="`Remove reference ${index + 1}`"
                    @click="remove(index)"
                    >Remove</Button
                >
            </div>
            <InputError
                :id="`reference-error-${index}`"
                :message="errors[`reference_images.${index}`]"
            />
        </div>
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
