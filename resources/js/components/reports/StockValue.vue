<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api, query } from '../../api';
import { auth } from '../../auth';
import { useReport } from '../../composables/useReport';
import { downloadCsv } from '../../csv';
import { money, number, t } from '../../kit/i18n';
import PieceBar from '../../kit/PieceBar.vue';
import MonthBars from './MonthBars.vue';
import ReportCard from './ReportCard.vue';

/** What the stock is worth now, line by line, and how its value moved over six months. */
const months = useReport(() => '/reports/value-by-month');
const warehouse = ref('');
const report = useReport(() => `/reports/inventory-valuation${query({ warehouse: warehouse.value })}`);

const warehouses = ref([]);
onMounted(async () => {
    if (auth.can('warehouses.view')) warehouses.value = (await api.get('/warehouses').catch(() => ({ data: [] }))).data;
});

// A large stock has thousands of lines. The total covers them all; the table draws the first ones until asked.
const firstRows = 50;
const showAll = ref(false);
watch(warehouse, () => (showAll.value = false));
const rows = computed(() => (showAll.value ? report.data.rows : report.data.rows.slice(0, firstRows)));
const share = (row) => (Number(report.data.total_value) ? (Number(row.value) / Number(report.data.total_value)) * 100 : 0);

const exportRows = () =>
    downloadCsv(
        t('reports.valuation'),
        [t('field.sku'), t('field.product'), t('field.warehouse'), t('field.quantity'), t('field.value')],
        report.data.rows.map((row) => [row.sku, row.name, row.warehouse, row.quantity, row.value]),
    );

const exportMonths = () =>
    downloadCsv(
        t('reports.byMonth'),
        [t('reports.month'), t('reports.cameIn'), t('reports.wentOut'), t('field.stockValue')],
        months.data.data.map((row) => [row.month, row.in, row.out, row.value]),
    );
</script>

<template>
    <div class="space-y-4">
        <ReportCard :title="t('reports.byMonth')" :hint="t('reports.byMonthHint')" :report="months" @export="exportMonths">
            <MonthBars :months="months.data.data" />
        </ReportCard>

        <ReportCard :title="t('reports.valuation')" :report="report" :empty="t('reports.noStock')" :is-empty="report.data?.rows.length === 0" @export="exportRows">
            <template #filters>
                <select v-model="warehouse" class="input w-auto! py-1!" :aria-label="t('field.warehouse')">
                    <option value="">{{ t('reports.allWarehouses') }}</option>
                    <option v-for="option in warehouses" :key="option.code" :value="option.code">{{ option.code }} · {{ option.name }}</option>
                </select>
            </template>
            <table class="data-table">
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
                    <tr v-if="rows.length < report.data.rows.length">
                        <td colspan="5"><button type="button" class="link" @click="showAll = true">{{ t('reports.showAll', { n: report.data.rows.length }) }}</button></td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="font-bold">
                        <td colspan="4">{{ t('common.total') }}</td>
                        <td class="num">{{ money(report.data.total_value) }}</td>
                    </tr>
                </tfoot>
            </table>
        </ReportCard>
    </div>
</template>
