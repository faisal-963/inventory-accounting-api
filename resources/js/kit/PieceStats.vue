<script setup>
/**
 * Key figures as pieces of one bar; the first is the one that matters most and carries the project colour.
 * `stats` = [{ label, value, note?, to?, danger? }]. A null value shows as "…" while it loads.
 * min-w-min: a piece never gets narrower than its number, so a large amount cannot run into the next piece.
 */
defineProps({ stats: { type: Array, required: true } });
</script>

<template>
    <div class="pieces flex-col sm:flex-row sm:flex-wrap xl:flex-nowrap">
        <component
            :is="stat.to ? 'RouterLink' : 'div'"
            v-for="(stat, i) in stats"
            :key="stat.label"
            :to="stat.to"
            class="block min-w-min! px-4 py-3 sm:flex-1 sm:basis-40 transition-transform"
            :class="[i === 0 ? 'sm:grow-[1.5] bg-piece text-on-piece' : 'bg-panel', stat.to ? 'hover:-translate-y-0.5' : '']"
        >
            <span class="block" :class="i === 0 ? 'opacity-90' : 'text-soft'">{{ stat.label }}</span>
            <strong class="block font-bold tabular-nums" :class="[i === 0 ? 'text-3xl' : 'text-2xl', stat.danger && i ? 'text-danger' : '']">{{ stat.value ?? '…' }}</strong>
            <span v-if="stat.note" class="block text-sm" :class="i === 0 ? 'opacity-90' : 'text-soft'">{{ stat.note }}</span>
        </component>
    </div>
</template>
