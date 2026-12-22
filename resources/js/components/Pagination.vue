<script setup>
import { computed } from 'vue';
import { number, t } from '../kit/i18n';

/**
 * Pager for Laravel's paginated resources. `meta` is the response's meta block:
 * { current_page, last_page, from, to, total, links: [{ url, label, active }] }.
 * Emits `change` with the page number to load.
 */
const props = defineProps({ meta: Object });
const emit = defineEmits(['change']);

// meta.links is [« Previous, 1, 2, …, 9, Next »]; keep the numbered ones and the "…" gaps.
const pages = computed(() => (props.meta?.links ?? []).slice(1, -1));
</script>

<template>
    <div v-if="meta?.total" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-soft">
        <p>{{ t('pager.showing', { from: number(meta.from), to: number(meta.to), total: number(meta.total) }) }}</p>
        <nav v-if="meta.last_page > 1" class="pieces items-center" :aria-label="t('pager.label')">
            <button class="btn-secondary py-1!" :disabled="meta.current_page <= 1" @click="emit('change', meta.current_page - 1)">{{ t('pager.previous') }}</button>
            <template v-for="(link, i) in pages" :key="i">
                <span v-if="!link.url" class="hidden px-2 sm:inline">…</span>
                <button
                    v-else
                    class="hidden min-w-9 rounded-md px-2 py-1 sm:inline-block"
                    :class="link.active ? 'bg-piece text-on-piece' : 'text-ink hover:bg-paper'"
                    :aria-current="link.active ? 'page' : undefined"
                    @click="emit('change', Number(link.label))"
                >
                    {{ link.label }}
                </button>
            </template>
            <button class="btn-secondary py-1!" :disabled="meta.current_page >= meta.last_page" @click="emit('change', meta.current_page + 1)">{{ t('pager.next') }}</button>
        </nav>
    </div>
</template>
