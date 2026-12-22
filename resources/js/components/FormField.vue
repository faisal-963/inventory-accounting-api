<script setup>
import { t } from '../kit/i18n';

/**
 * Label + input (slot) + the first validation message for this field.
 * `errors` is the 422 `errors` object from the API, `name` the field to look up in it.
 */
defineProps({
    label: String,
    name: String,
    errors: { type: Object, default: () => ({}) },
    hint: String,
    optional: Boolean,
});
</script>

<template>
    <label class="block">
        <span class="mb-1 block font-semibold">
            {{ label }}
            <span v-if="optional" class="font-normal text-soft">{{ t('common.optional') }}</span>
        </span>
        <slot />
        <span v-if="errors?.[name]" class="mt-1 block text-sm text-danger" role="alert">{{ errors[name][0] }}</span>
        <span v-else-if="hint" class="mt-1 block text-sm text-soft">{{ hint }}</span>
    </label>
</template>
