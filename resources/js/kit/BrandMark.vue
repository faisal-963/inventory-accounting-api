<script setup>
/** The mark: an F cut from three bars. It takes the text colour, or the three project colours with `full`. */
defineProps({ full: Boolean });
</script>

<template>
    <svg viewBox="0 0 40 48" fill="currentColor" aria-hidden="true" class="brand-mark shrink-0">
        <rect width="11" height="48" :fill="full ? 'var(--a)' : undefined" />
        <rect x="13" width="27" height="11" :fill="full ? 'var(--b)' : undefined" />
        <rect x="13" y="19" width="18" height="11" :fill="full ? 'var(--c)' : undefined" />
    </svg>
</template>

<style>
.brand-mark rect { transition: transform .35s var(--ease); }
:is(a, button):hover > .brand-mark rect:nth-child(2) { transform: translateX(2px); }
:is(a, button):hover > .brand-mark rect:nth-child(3) { transform: translateX(4px); }
</style>
