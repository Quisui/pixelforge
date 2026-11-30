<script setup lang="ts">
import InputError from '@/components/InputError.vue';
defineProps<{ error?: string }>();
const model = defineModel<string>({ required: true });
</script>
<template>
    <div class="space-y-2">
        <label for="prompt" class="font-semibold">Prompt</label>
        <textarea
            id="prompt"
            v-model="model"
            name="prompt"
            rows="7"
            maxlength="4000"
            required
            class="prompt-input w-full resize-y"
            placeholder="Describe the image you want to make…"
            :aria-invalid="!!error"
            :aria-describedby="error ? 'prompt-error' : 'prompt-help'"
        />
        <p id="prompt-help" class="text-sm text-muted-foreground">
            Describe the subject, setting, and style. Up to 4,000 characters.
        </p>
        <InputError id="prompt-error" :message="error" />
    </div>
</template>
