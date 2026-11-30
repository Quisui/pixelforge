<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
defineProps<{ index: number; error?: string }>();
const url = defineModel<string>({ required: true });
defineEmits<{ remove: [] }>();
</script>
<template>
    <div class="space-y-1">
        <label :for="`reference-${index}`" class="text-sm"
            >Reference {{ index + 1 }}</label
        >
        <div class="flex gap-2">
            <Input
                :id="`reference-${index}`"
                v-model="url"
                :name="`reference_images.${index}`"
                type="url"
                pattern="https://.*"
                placeholder="https://example.com/image.png"
                :aria-invalid="!!error"
                :aria-describedby="`reference-error-${index}`"
                class="min-w-0"
            />
            <Button
                type="button"
                variant="outline"
                :aria-label="`Remove reference ${index + 1}`"
                @click="$emit('remove')"
                >Remove</Button
            >
        </div>
        <InputError :id="`reference-error-${index}`" :message="error" />
    </div>
</template>
