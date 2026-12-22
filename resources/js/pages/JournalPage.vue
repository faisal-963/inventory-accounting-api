<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../api';
import Card from '../components/Card.vue';
import EmptyState from '../components/EmptyState.vue';
import JournalLines from '../components/JournalLines.vue';
import PageHeader from '../components/PageHeader.vue';
import { date, t } from '../kit/i18n';
import { entryDescription } from '../labels';

const entries = ref([]);
const page = ref(1);
const lastPage = ref(1);
const loading = ref(true);
const loadError = ref('');

async function load(next = 1) {
    loading.value = true;
    loadError.value = '';
    try {
        const response = await api.get(`/journal-entries?page=${next}`);
        entries.value = next === 1 ? response.data : [...entries.value, ...response.data];
        page.value = response.meta.current_page;
        lastPage.value = response.meta.last_page;
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(() => load());
</script>

<template>
    <PageHeader :title="t('nav.journal')" :subtitle="t('journal.subtitle')" />

    <EmptyState v-if="loadError" error :title="t('journal.loadFailed')" :message="loadError">
        <button class="btn-secondary" @click="load()">{{ t('common.retry') }}</button>
    </EmptyState>
    <EmptyState v-else-if="!loading && !entries.length" :title="t('journal.empty')" />

    <div v-else class="grid items-start gap-3 xl:grid-cols-2">
        <Card v-for="entry in entries" :key="entry.id" class="border-t-4 border-piece">
            <div class="mb-1 flex flex-wrap justify-between gap-x-4">
                <h2 class="font-semibold">{{ entryDescription(entry) }}</h2>
                <span class="text-soft">{{ date(entry.date) }}</span>
            </div>
            <JournalLines :lines="entry.lines" />
            <p class="mt-2 text-sm text-soft">
                {{ t('journal.entry', { id: `#${entry.id}` }) }}<template v-if="entry.source?.type === 'stock_movement'">{{ t('common.comma') }}{{ t('journal.source', { id: `#${entry.source.id}` }) }}</template>
            </p>
        </Card>
    </div>

    <button v-if="page < lastPage" class="btn-secondary mt-6" :disabled="loading" @click="load(page + 1)">{{ loading ? t('common.loading') : t('journal.more') }}</button>
</template>
