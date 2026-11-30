<script setup lang="ts">
import InputError from '@/components/InputError.vue';
defineProps<{ sizeError?: string; qualityError?: string }>();
const size = defineModel<string>('size', { required: true });
const quality = defineModel<string>('quality', { required: true });
</script>
<template>
    <div class="grid gap-6 sm:grid-cols-2">
        <fieldset :aria-describedby="sizeError ? 'size-error' : undefined">
            <legend class="mb-3 font-semibold">Size</legend>
            <label
                v-for="option in ['1024x1024', '1536x1024', '1024x1536']"
                :key="option"
                class="generation-option"
            >
                <input
                    v-model="size"
                    type="radio"
                    name="size"
                    :value="option"
                /> <span>{{ option }}</span>
            </label>
            <InputError id="size-error" :message="sizeError" />
        </fieldset>
        <fieldset
            :aria-describedby="qualityError ? 'quality-error' : undefined"
        >
            <legend class="mb-3 font-semibold">Quality</legend>
            <label
                v-for="option in ['low', 'medium', 'high']"
                :key="option"
                class="generation-option"
            >
                <input
                    v-model="quality"
                    type="radio"
                    name="quality"
                    :value="option"
                /> <span class="capitalize">{{ option }}</span>
            </label>
            <InputError id="quality-error" :message="qualityError" />
        </fieldset>
    </div>
</template>
