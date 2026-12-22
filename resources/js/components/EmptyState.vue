<script setup>
/** A hatched area: nothing here yet. Says so in one line; the slot holds the button that changes it. */
defineProps({ title: String, message: String, error: Boolean });
</script>

<template>
    <div class="hatch flex flex-col items-center gap-3 px-4 py-10 text-center" :style="error ? { '--h': 'var(--danger)' } : undefined" :role="error ? 'alert' : undefined">
        <p class="hatch-label font-semibold" :class="error ? 'text-danger' : ''">{{ title }}</p>
        <p v-if="message" class="hatch-label max-w-md">{{ message }}</p>
        <slot />
    </div>
</template>
