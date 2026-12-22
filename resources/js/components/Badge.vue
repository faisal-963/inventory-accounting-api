<script setup>
/**
 * A status in words on a light tint: <Badge tone="good">Active</Badge>, <Badge tone="warn">Low stock</Badge>.
 * The word carries the meaning; the tint only helps to spot it.
 */
defineProps({ tone: { type: String, default: 'quiet' } });

const tones = {
    quiet: 'bg-soft/15 text-soft',
    good: 'bg-piece/15 text-ink',
    warn: 'bg-warn/15 text-warn',
    danger: 'bg-danger/12 text-danger',
};
</script>

<template>
    <span class="inline-block rounded-md px-2 text-sm font-semibold whitespace-nowrap" :class="tones[tone]"><slot /></span>
</template>
