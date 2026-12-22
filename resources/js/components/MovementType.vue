<script setup>
import { t } from '../kit/i18n';

/** A movement type in words with a small arrow that shows which way the stock went. */
defineProps({ type: { type: String, required: true }, iconOnly: Boolean });

const icons = {
    receipt: 'M8 1v8M4 5.5 8 9.500l4-4M1 14h14', // down into the store
    issue: 'M8 10V2M4 5.500 8 1.500l4 4M1 14h14', // up and out
    transfer: 'M1 5h13M10.500 1.500 14 5l-3.500 3.500M15 11H2M5.500 7.500 2 11l3.500 3.500', // from one to the other
    adjustment: 'M8 1v8M4 5h8M4 14h8', // plus or minus
};
</script>

<template>
    <span class="inline-flex items-center gap-2">
        <svg viewBox="0 0 16 16" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path :d="icons[type]" /></svg>
        <template v-if="!iconOnly">{{ t(`movements.types.${type}`) }}</template>
    </span>
</template>
