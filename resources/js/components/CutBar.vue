<script setup>
/**
 * One bar cut into pieces whose widths follow `size`, starting at the inline start.
 *
 * `pieces` = [{ key, size, text, note?, title? }]. The first piece takes the project colour because it
 * is the one that matters most (the next batch out, the largest product); the others are tints of it
 * that get lighter along the bar. The kerf separates them, so they never rely on the shade alone.
 */
defineProps({ pieces: { type: Array, required: true }, label: { type: String, required: true } });

// A piece keeps room for its figure (min-width) even when its share is tiny.
const styleOf = (piece, i) => ({
    flex: `${piece.size} 1 0`,
    minWidth: '2.6rem',
    color: i ? 'var(--ink)' : 'var(--on-p)',
});
</script>

<script>
/** Colour of the piece at position i; also used for the swatches in the table under a bar. */
export const tint = (i) => (i ? `color-mix(in srgb, var(--p) ${Math.max(50 - i * 9, 22)}%, var(--panel))` : 'var(--p)');
</script>

<template>
    <div class="pieces h-14 overflow-x-auto" role="img" :aria-label="label">
        <div v-for="(piece, i) in pieces" :key="piece.key" class="@container relative flex flex-col justify-center px-1 text-center leading-snug" :style="styleOf(piece, i)" :title="piece.title">
            <!-- The colour is a layer of its own, so that the cutting motion does not stretch the figures. -->
            <span class="cut absolute inset-0" :style="{ background: tint(i), animationDelay: `${Math.min(i, 6) * 60}ms` }"></span>
            <strong class="relative truncate tabular-nums">{{ piece.text }}</strong>
            <span v-if="piece.note" class="relative hidden truncate text-sm @min-[4rem]:block"><bdi dir="ltr">{{ piece.note }}</bdi></span>
        </div>
    </div>
</template>
