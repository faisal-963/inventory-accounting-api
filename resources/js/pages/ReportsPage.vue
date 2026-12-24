<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api, query } from '../api';
import { auth } from '../auth';
import AccountName from '../components/AccountName.vue';
import Badge from '../components/Badge.vue';
import Card from '../components/Card.vue';
import EmptyState from '../components/EmptyState.vue';
import PageHeader from '../components/PageHeader.vue';
import { downloadCsv } from '../csv';
import { money, number, t } from '../kit/i18n';
import { accountName } from '../labels';
import PieceBar from '../kit/PieceBar.vue';

const warehouses = ref([]);
const warehouse = ref('');
const valuation = ref(null);
const trialBalance = ref(null);
const loadError = ref('');

// A large stock has thousands of lines. The total covers them all; the table draws the first ones until asked.
const firstRows = 50;
const showAll = ref(false);
const rows = computed(() => (showAll.value ? valuation.value?.rows : valuation.value?.rows.slice(0, firstRows)));

async function loadValuation() {
    showAll.value = false;
    valuation.value = await api.get(`/reports/inventory-valuation${query({ warehouse: warehouse.value })}`);
}

async function load() {
    loadError.value = '';
    try {
        const [w, tb] = await Promise.all([auth.can('warehouses.view') ? api.get('/warehouses') : { data: [] }, api.get('/reports/trial-balance'), loadValuation()]);
        warehouses.value = w.data;
        trialBalance.value = tb;
    } catch (e) {
        loadError.value = e.message;
    }
}

onMounted(load);
watch(warehouse, () => loadValuation().catch((e) => (loadError.value = e.message)));

const total = computed(() => Number(valuation.value?.total_value ?? 0));
const share = (row) => (total.value ? (Number(row.value) / total.value) * 100 : 0);

function exportValuation() {
    downloadCsv(
        t('reports.valuation'),
        [t('field.sku'), t('field.product'), t('field.warehouse'), t('field.quantity'), t('field.value')],
        valuation.value.rows.map((row) => [row.sku, row.name, row.warehouse, row.quantity, row.value]),
    );
}

function exportTrialBalance() {
    downloadCsv(
        t('reports.trialBalance'),
        [t('field.code'), t('field.account'), t('field.type'), t('field.debit'), t('field.credit'), t('field.balance')],
        trialBalance.value.rows.map((row) => [row.account, accountName(row.account, row.name), t(`accounts.types.${row.type}`), row.debit, row.credit, row.balance]),
    );
}
</script>

<template>
    <PageHeader :title="t('nav.reports')" :subtitle="t('reports.subtitle')" />

    <EmptyState v-if="loadError" error :title="t('reports.loadFailed')" :message="loadError">
        <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
    </EmptyState>

    <div v-else class="grid items-start gap-4 2xl:grid-cols-2">
        <Card :title="t('reports.valuation')">
            <template #action>
                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="warehouse" class="input w-auto! py-1!" :aria-label="t('field.warehouse')">
                        <option value="">{{ t('reports.allWarehouses') }}</option>
                        <option v-for="option in warehouses" :key="option.code" :value="option.code">{{ option.code }} · {{ option.name }}</option>
                    </select>
                    <button v-if="valuation?.rows.length" type="button" class="btn-secondary py-1!" @click="exportValuation">{{ t('common.export') }}</button>
                </div>
            </template>
            <EmptyState v-if="valuation && !valuation.rows.length" :title="t('reports.noStock')" />
            <table v-else class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('field.product') }}</th>
                        <th>{{ t('field.warehouse') }}</th>
                        <th class="w-1/4 min-w-28">{{ t('reports.share') }}</th>
                        <th class="num">{{ t('field.quantity') }}</th>
                        <th class="num">{{ t('field.value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!valuation"><td colspan="5" class="text-soft">{{ t('common.loading') }}</td></tr>
                    <tr v-for="row in rows" :key="row.sku + row.warehouse">
                        <td>
                            <RouterLink :to="`/products/${row.sku}`" class="link"><bdi>{{ row.name }}</bdi></RouterLink>
                            <span class="block text-sm text-soft"><bdi>{{ row.sku }}</bdi></span>
                        </td>
                        <td><bdi>{{ row.warehouse }}</bdi></td>
                        <td><PieceBar :percent="share(row)" :label="`${Math.round(share(row))}%`" class="h-3!" /></td>
                        <td class="num">{{ number(row.quantity) }}</td>
                        <td class="num">{{ money(row.value) }}</td>
                    </tr>
                    <tr v-if="rows && rows.length < valuation.rows.length">
                        <td colspan="5"><button type="button" class="link" @click="showAll = true">{{ t('reports.showAll', { n: valuation.rows.length }) }}</button></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="font-bold">
                        <td colspan="4">{{ t('common.total') }}</td>
                        <td class="num">{{ valuation ? money(valuation.total_value) : '…' }}</td>
                    </tr>
                </tfoot>
            </table>
        </Card>

        <Card :title="t('reports.trialBalance')">
            <template #action>
                <div v-if="trialBalance?.rows.length" class="flex flex-wrap items-center gap-2">
                    <Badge :tone="trialBalance.balanced ? 'good' : 'danger'">{{ trialBalance.balanced ? `✓ ${t('reports.balanced')}` : `✗ ${t('reports.unbalanced')}` }}</Badge>
                    <button type="button" class="btn-secondary py-1!" @click="exportTrialBalance">{{ t('common.export') }}</button>
                </div>
            </template>
            <EmptyState v-if="trialBalance && !trialBalance.rows.length" :title="t('reports.noEntries')" />
            <table v-else class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('field.account') }}</th>
                        <th>{{ t('field.type') }}</th>
                        <th class="num">{{ t('field.debit') }}</th>
                        <th class="num">{{ t('field.credit') }}</th>
                        <th class="num">{{ t('field.balance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!trialBalance"><td colspan="5" class="text-soft">{{ t('common.loading') }}</td></tr>
                    <tr v-for="row in trialBalance?.rows" :key="row.account">
                        <td><AccountName :code="row.account" :name="row.name" /></td>
                        <td class="text-soft">{{ t(`accounts.types.${row.type}`) }}</td>
                        <td class="num">{{ money(row.debit) }}</td>
                        <td class="num">{{ money(row.credit) }}</td>
                        <td class="num">{{ money(row.balance) }}</td>
                    </tr>
                </tbody>
                <tfoot v-if="trialBalance">
                    <tr class="font-bold">
                        <td colspan="2">{{ t('common.total') }}</td>
                        <td class="num">{{ money(trialBalance.total_debit) }}</td>
                        <td class="num">{{ money(trialBalance.total_credit) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </Card>
    </div>
</template>
