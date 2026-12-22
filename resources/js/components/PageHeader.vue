<script setup>
defineProps({ title: String, subtitle: String });
</script>

<template>
    <header class="mb-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold sm:text-3xl">{{ title }}</h1>
            <p v-if="subtitle" class="mt-1 max-w-[70ch] text-pretty text-soft">{{ subtitle }}</p>
        </div>
        <slot />
    </header>
</template>
