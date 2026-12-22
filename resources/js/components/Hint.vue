<script setup>
import { ref } from 'vue';
import { t } from '../kit/i18n';

/** A short "try this" for first-time visitors. Once dismissed it stays away in this browser. */
const props = defineProps({ id: { type: String, required: true } });

const key = `hint:${props.id}`;
const visible = ref(!localStorage.getItem(key));

function dismiss() {
    localStorage.setItem(key, 'seen');
    visible.value = false;
}
</script>

<template>
    <p v-if="visible" class="mb-4 flex items-center gap-3 border-s-[6px] border-piece bg-panel px-4 py-2">
        <span class="flex-1"><slot /></span>
        <button type="button" class="px-1 text-xl leading-none text-soft hover:text-ink" :aria-label="t('common.dismiss')" @click="dismiss">&times;</button>
    </p>
</template>
