<script setup>
/**
 * One bar cut into parts, with the name and the figure of each part under it.
 * `parts` = [{ label, note, percent, color, on }]; `on` is the text colour on that part.
 */
defineProps({ parts: { type: Array, required: true } });
</script>

<template>
    <div class="mb-5">
        <div class="pieces h-12" aria-hidden="true">
            <template v-for="part in parts" :key="part.label">
                <span v-if="part.percent > 0" class="cut grid min-w-1 place-items-center overflow-hidden text-sm font-bold" :style="{ width: `${part.percent}%`, background: part.color, color: part.on }">
                    {{ part.percent >= 8 ? `${Math.round(part.percent)}%` : '' }}
                </span>
            </template>
        </div>
        <ul class="mt-2 flex flex-wrap gap-x-6 gap-y-1">
            <li v-for="part in parts" :key="part.label" class="flex items-center gap-2">
                <i class="h-4 w-2.5 shrink-0" :style="{ background: part.color }" aria-hidden="true"></i>
                <span class="font-semibold">{{ part.label }}</span>
                <span class="text-soft">{{ part.note }}</span>
            </li>
        </ul>
    </div>
</template>
