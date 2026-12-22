<script setup>
/** A flat panel. A wide table scrolls inside it instead of making the page scroll sideways. */
defineProps({ title: String });
</script>

<template>
    <section class="min-w-0 bg-panel p-4 sm:p-5">
        <header v-if="title || $slots.action" class="mb-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
            <h2 class="text-lg font-semibold">{{ title }}</h2>
            <slot name="action" />
        </header>
        <!-- relative: the hidden .sr-only headings are positioned, and would otherwise stick out of the scrolling area. -->
        <div class="relative -mx-1 overflow-x-auto px-1"><slot /></div>
    </section>
</template>
