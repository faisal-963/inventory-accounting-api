<script setup>
import { nextTick, ref, watch } from 'vue';
import { t } from '../kit/i18n';

/**
 * Row of tabs that are links, so the chosen tab lives in the URL: it survives a refresh, the Back button works
 * and the dashboard can link straight to it. `tabs` = [{ key, label, to, count? }]; no number while count is null.
 */
const props = defineProps({ tabs: Array, current: String });

// On a phone the row scrolls sideways: keep the chosen tab in sight.
const row = ref(null);
watch(
    () => props.current,
    async () => {
        await nextTick();
        row.value?.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    },
    { immediate: true },
);
</script>

<template>
    <nav ref="row" class="pieces mb-4 overflow-x-auto" :aria-label="t('common.views')">
        <RouterLink v-for="tab in tabs" :key="tab.key" :to="tab.to" class="tab" :aria-current="tab.key === current ? 'page' : undefined">
            {{ tab.label }}
            <span v-if="tab.count != null" class="tabular-nums" :class="tab.urgent && tab.count ? 'bg-danger px-1.5 text-sm font-semibold text-on-danger' : 'text-soft'">{{ tab.count }}</span>
        </RouterLink>
    </nav>
</template>

<style scoped>
.tab { flex: none; display: flex; align-items: center; gap: .5rem; padding: .4rem .9rem; background: var(--paper); border-block-end: 4px solid transparent; white-space: nowrap; outline-offset: -3px; transition: background .15s; }
.tab:hover { border-color: var(--line); }
.tab[aria-current] { border-color: var(--p); font-weight: 600; }
</style>
