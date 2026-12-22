<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, query } from '../api';
import { money, number, t } from '../kit/i18n';
import { day } from '../labels';
import Card from './Card.vue';
import EmptyState from './EmptyState.vue';
import MovementType from './MovementType.vue';
import Pagination from './Pagination.vue';

/**
 * The recorded movements, newest first. The address holds the filters, so other pages can link to a
 * filtered list (?type=issue, ?supplier=SUP-001) and a refresh keeps it. `highlight` marks the movement just recorded.
 */
defineProps({ highlight: Number });

const route = useRoute();
const router = useRouter();

const recent = ref([]);
const meta = ref(null);
const loading = ref(true);
const loadError = ref('');
const page = ref(1);
const filters = reactive({ type: '', supplier: '', sku: '' });

function filtersFromUrl() {
    // ?sku= next to ?record= is meant for the form above, not for the list.
    Object.assign(filters, { type: route.query.type ?? '', supplier: route.query.supplier ?? '', sku: route.query.record ? '' : (route.query.sku ?? '') });
}
filtersFromUrl();
watch(() => route.query, () => route.name === 'movements' && filtersFromUrl());

async function loadRecent() {
    loading.value = true;
    loadError.value = '';
    try {
        const response = await api.get(`/stock/movements${query({ ...filters, page: page.value })}`);
        recent.value = response.data;
        meta.value = response.meta;
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}
watch(filters, () => {
    page.value = 1;
    loadRecent();
});
function goTo(next) {
    page.value = next;
    loadRecent();
}

/** The address holds the filters, so a filtered list can be linked to and survives a refresh. */
function setFilter(change) {
    const used = Object.entries({ ...filters, ...change }).filter(([, value]) => value);
    router.replace({ query: Object.fromEntries(used) });
}
const hasFilters = computed(() => Boolean(filters.type || filters.supplier || filters.sku));

onMounted(loadRecent);
defineExpose({ refresh: loadRecent });
</script>

<template>
    <Card :title="t('movements.history')">
        <template #action>
            <div class="flex flex-wrap items-center gap-2">
                <button v-if="filters.supplier" type="button" class="btn-secondary py-1!" :title="t('movements.removeFilter')" @click="setFilter({ supplier: '' })">{{ t('movements.bySupplier', { code: filters.supplier }) }} &times;</button>
                <button v-if="filters.sku" type="button" class="btn-secondary py-1!" :title="t('movements.removeFilter')" @click="setFilter({ sku: '' })">{{ t('movements.byProduct', { sku: filters.sku }) }} &times;</button>
                <select :value="filters.type" class="input w-auto! py-1!" :aria-label="t('field.type')" @change="setFilter({ type: $event.target.value })">
                    <option value="">{{ t('movements.allTypes') }}</option>
                    <option v-for="type in ['receipt', 'issue', 'transfer', 'adjustment']" :key="type" :value="type">{{ t(`movements.types.${type}`) }}</option>
                </select>
            </div>
        </template>

        <EmptyState v-if="loadError" error :title="loadError">
            <button class="btn-secondary" @click="loadRecent">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !recent.length" :title="hasFilters ? t('movements.noMatch') : t('movements.empty')">
            <button v-if="hasFilters" class="btn-secondary" @click="router.replace({ query: {} })">{{ t('common.clearFilters') }}</button>
        </EmptyState>
        <table v-else class="data-table" :class="loading ? 'opacity-60' : ''">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ t('field.type') }}</th>
                    <th>{{ t('field.product') }}</th>
                    <th>{{ t('field.from') }}</th>
                    <th>{{ t('field.to') }}</th>
                    <th>{{ t('field.date') }}</th>
                    <th class="num">{{ t('field.quantity') }}</th>
                    <th class="num">{{ t('field.cost') }}</th>
                    <th>{{ t('field.supplier') }}</th>
                    <th>{{ t('field.reference') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && !recent.length"><td colspan="10" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="movement in recent" :key="movement.id" :class="movement.id === highlight ? 'land bg-piece/10' : ''">
                    <td class="text-soft">{{ movement.id }}</td>
                    <td><MovementType :type="movement.type" /></td>
                    <td><RouterLink :to="`/products/${movement.sku}`" class="link"><bdi>{{ movement.sku }}</bdi></RouterLink></td>
                    <!-- A receipt comes from outside into its warehouse; everything else starts there. -->
                    <td><bdi>{{ movement.type === 'receipt' ? '' : movement.warehouse }}</bdi></td>
                    <td><bdi>{{ movement.type === 'receipt' ? movement.warehouse : movement.to_warehouse }}</bdi></td>
                    <td>{{ day(movement.occurred_at) }}</td>
                    <td class="num">{{ number(movement.quantity) }}</td>
                    <td class="num">{{ money(movement.total_cost) }}</td>
                    <td class="text-soft"><bdi>{{ movement.supplier?.name }}</bdi></td>
                    <td class="text-soft"><bdi>{{ movement.reference }}</bdi></td>
                </tr>
            </tbody>
        </table>
        <Pagination :meta="meta" @change="goTo" />
    </Card>
</template>
