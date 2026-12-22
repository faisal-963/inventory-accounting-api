<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';

/**
 * Search box for v-model that waits until the user stops typing (debounce),
 * so typing "bolt" sends one request instead of four.
 */
const props = defineProps({
    modelValue: { type: String, default: '' },
    placeholder: String,
    delay: { type: Number, default: 300 },
});
const emit = defineEmits(['update:modelValue']);

const text = ref(props.modelValue);
let timer;

watch(text, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => emit('update:modelValue', value.trim()), props.delay);
});

// Keep the box in sync when the parent clears the filter.
watch(
    () => props.modelValue,
    (value) => {
        if (value !== text.value.trim()) text.value = value;
    },
);

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <input v-model="text" type="search" :placeholder="placeholder" :aria-label="placeholder" class="input" />
</template>
