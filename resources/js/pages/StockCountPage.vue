<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import { api, query } from '../api';
import Card from '../components/Card.vue';
import EmptyState from '../components/EmptyState.vue';
import FormField from '../components/FormField.vue';
import Hint from '../components/Hint.vue';
import PageHeader from '../components/PageHeader.vue';
import SearchInput from '../components/SearchInput.vue';
import { number, t } from '../kit/i18n';
import { stockAlerts } from '../stockAlerts';
import { toast } from '../toast';

/**
 * Counting a whole warehouse. Each line starts with an empty "counted"; what stays empty was not
 * counted and is not sent. The API books the differences as ordinary adjustments.
 */
const warehouses = ref([]);
const warehouse = ref('');
const reference = ref('');
const lines = ref([]);
const search = ref('');
const loading = ref(true);
const loadError = ref('');
const saving = ref(false);
const saveError = ref('');

async function loadSheet() {
    loading.value = true;
    loadError.value = '';
    saveError.value = '';
    try {
        const { data } = await api.get(`/stock/count${query({ warehouse: warehouse.value })}`);
        lines.value = data.map((line) => reactive({ ...line, counted: '' }));
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

async function start() {
    loadError.value = '';
    try {
        warehouses.value = (await api.get('/warehouses')).data.filter((option) => option.is_active);
        warehouse.value = warehouses.value[0]?.code ?? '';
    } catch (e) {
        loadError.value = e.message;
        loading.value = false;
        return;
    }
    if (warehouse.value) await loadSheet();
    else loading.value = false;
}
onMounted(start);

// A number input gives '' when it is empty, otherwise a number.
const counted = computed(() => lines.value.filter((line) => line.counted !== ''));
const difference = (line) => (line.counted === '' ? 0 : line.counted - line.expected);
const differences = computed(() => counted.value.filter((line) => difference(line) !== 0));

// Thousands of rows with inputs would make the page slow, so it draws the first ones and the search finds the rest.
const maxRows = 100;
const matches = computed(() => {
    const term = search.value.toLowerCase();
    return lines.value.filter((line) => `${line.sku} ${line.name}`.toLowerCase().includes(term));
});

const mayLeave = () => !counted.value.length || window.confirm(t('count.leave'));
onBeforeRouteLeave(mayLeave);

function chooseWarehouse(event) {
    if (!mayLeave()) {
        event.target.value = warehouse.value; // put the old choice back
        return;
    }
    warehouse.value = event.target.value;
    loadSheet();
}

async function save() {
    saving.value = true;
    saveError.value = '';
    try {
        const { data } = await api.post('/stock/count', {
            warehouse: warehouse.value,
            reference: reference.value || null,
            lines: counted.value.map(({ sku, expected, counted, unit_cost }) => ({ sku, expected, counted, unit_cost: unit_cost || null })),
        });
        toast.success(data.length ? t('count.saved', { n: data.length }) : t('count.savedNone'));
        reference.value = '';
        stockAlerts.refresh();
        await loadSheet();
    } catch (e) {
        saveError.value = e.message;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <PageHeader :title="t('nav.count')" :subtitle="t('count.subtitle')" />
    <Hint id="count">{{ t('count.tip') }}</Hint>

    <Card>
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <FormField :label="t('field.warehouse')">
                <select :value="warehouse" class="input w-auto!" @change="chooseWarehouse">
                    <option v-for="option in warehouses" :key="option.code" :value="option.code">{{ option.code }} · {{ option.name }}</option>
                </select>
            </FormField>
            <SearchInput v-model="search" :placeholder="t('count.search')" class="max-w-xs" />
        </div>

        <EmptyState v-if="loadError" error :title="t('count.loadFailed')" :message="loadError">
            <button class="btn-secondary" @click="warehouse ? loadSheet() : start()">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !matches.length" :title="lines.length ? t('count.noMatch') : t('count.empty')" />
        <!-- On a phone every row becomes a small block, so the box for the count is always in view. -->
        <table v-else class="data-table max-md:block" :class="loading ? 'opacity-60' : ''">
            <thead class="max-md:hidden">
                <tr>
                    <th>{{ t('field.product') }}</th>
                    <th class="num">{{ t('count.expected') }}</th>
                    <th class="w-32">{{ t('count.counted') }}</th>
                    <th class="num">{{ t('count.difference') }}</th>
                    <th class="w-44">{{ t('field.unitCost') }}</th>
                </tr>
            </thead>
            <tbody class="max-md:block">
                <tr v-if="loading && !lines.length"><td colspan="5" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="line in matches.slice(0, maxRows)" :key="line.sku" class="max-md:grid max-md:grid-cols-2 max-md:items-center max-md:border-b max-md:border-line max-md:*:border-0" :class="difference(line) ? 'bg-warn/10' : ''">
                    <td class="max-md:col-span-2 max-md:pb-0! max-md:whitespace-normal">
                        <bdi>{{ line.name }}</bdi>
                        <span class="block text-sm text-soft"><bdi>{{ line.sku }}</bdi></span>
                    </td>
                    <td class="num max-md:text-start! max-md:[direction:inherit]!"><span class="text-soft md:hidden">{{ t('count.expected') }}: </span>{{ number(line.expected) }} <bdi class="text-soft">{{ line.unit }}</bdi></td>
                    <td><input v-model="line.counted" type="number" min="0" step="1" class="input py-1!" :aria-label="`${t('count.counted')}: ${line.name}`" /></td>
                    <td class="num font-semibold max-md:text-start! max-md:[direction:inherit]!" :class="difference(line) ? '' : 'max-md:hidden'"><span class="font-normal text-soft md:hidden">{{ t('count.difference') }}: </span><bdi v-if="line.counted !== ''" dir="ltr">{{ number(difference(line), { signDisplay: 'exceptZero' }) }}</bdi></td>
                    <td :class="difference(line) > 0 ? '' : 'max-md:hidden'">
                        <!-- Only stock that was found needs a cost: missing stock leaves at the cost of its batch. -->
                        <span v-if="difference(line) > 0" class="block text-sm text-soft md:hidden">{{ t('field.unitCost') }}</span>
                        <input v-if="difference(line) > 0" v-model="line.unit_cost" inputmode="decimal" class="input py-1!" :placeholder="t('count.costHint')" :aria-label="`${t('field.unitCost')}: ${line.name}`" />
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-if="matches.length > maxRows" class="mt-2 text-sm text-soft">{{ t('count.more', { shown: maxRows, n: matches.length }) }}</p>

        <form v-if="lines.length" class="mt-4 flex flex-wrap items-end gap-3 border-t border-line pt-4" @submit.prevent="save">
            <FormField :label="t('field.reference')" optional>
                <input v-model="reference" maxlength="100" class="input" :placeholder="t('count.referenceHint')" />
            </FormField>
            <button class="btn" :disabled="saving || !counted.length">{{ saving ? t('common.saving') : t('count.save') }}</button>
            <span class="py-2 text-soft" aria-live="polite">{{ t('count.summary', { lines: counted.length, n: differences.length }) }}</span>
            <p v-if="saveError" class="w-full text-danger" role="alert">{{ saveError }}</p>
        </form>
    </Card>
</template>
