<script setup>
/** A bar cut at `percent`; the rest is hatched because it is what remains. Pass `label` for screen readers. */
defineProps({ percent: { type: Number, required: true }, label: String, color: { type: String, default: 'var(--p)' } });
</script>

<template>
    <div class="pieces h-5" role="img" :aria-label="label">
        <span v-if="percent > 0" class="cut" :style="{ width: `${Math.min(percent, 100)}%`, background: color }"></span>
        <span v-if="percent < 100" class="hatch flex-1"></span>
    </div>
</template>
