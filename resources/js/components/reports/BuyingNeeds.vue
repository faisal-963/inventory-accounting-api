<script setup>
import { computed } from 'vue';
import { auth } from '../../auth';
import { useReport } from '../../composables/useReport';
import { downloadCsv } from '../../csv';
import { money, number, t } from '../../kit/i18n';
import Badge from '../Badge.vue';
import ReportCard from './ReportCard.vue';

/** What will run out, when, and how much to order. One press turns the lines of a supplier into a purchase order. */
const report = useReport(() => '/reports/buying-needs');
const rows = computed(() => report.data?.data ?? []);
const cost = (row) => row.suggested * Number(row.unit_cost ?? 0);

/** The lines of each supplier together, because an order goes to one supplier. */
const suppliers = computed(() =>
    Object.values(Object.groupBy(rows.value, (row) => row.supplier?.code ?? '')).map((lines) => ({
        supplier: lines[0].supplier,
        lines,
        total: lines.reduce((sum, row) => sum + cost(row), 0),
    })),
);

const daysLeft = (row) => (row.days_left === null ? t('reports.notMoving') : t('reports.days', { n: row.days_left }));

const exportRows = () =>
    downloadCsv(
        t('reports.tabs.buying'),
        [t('field.supplier'), t('field.sku'), t('field.product'), t('field.onHand'), t('reports.onOrder'), t('reports.perWeek'), t('reports.lasts'), t('reports.suggested'), t('field.unitCost')],
        rows.value.map((row) => [row.supplier?.name, row.sku, row.name, row.on_hand, row.on_order, row.per_week, row.days_left, row.suggested, row.unit_cost]),
    );
</script>

<template>
    <ReportCard :title="t('reports.buying')" :hint="t('reports.buyingHint')" :report="report" :empty="t('reports.buyingEmpty')" :is-empty="!rows.length" @export="exportRows">
        <section v-for="{ supplier, lines, total } in suppliers" :key="supplier?.code ?? ''" class="mb-6 last:mb-0">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold"><bdi>{{ supplier?.name ?? t('reports.noSupplier') }}</bdi></h3>
                <RouterLink v-if="supplier && auth.can('purchases.manage')" :to="{ path: '/purchases', query: { new: 1, supplier: supplier.code } }" class="btn py-1!">{{ t('reports.orderThis', { total: money(total) }) }}</RouterLink>
            </div>
            <div class="overflow-x-auto">
                <table class="data-table min-w-2xl table-fixed">
                    <thead>
                        <tr>
                            <th class="w-2/5">{{ t('field.product') }}</th>
                            <th class="num">{{ t('field.onHand') }}</th>
                            <th class="num">{{ t('reports.onOrder') }}</th>
                            <th class="num">{{ t('reports.perWeek') }}</th>
                            <th>{{ t('reports.lasts') }}</th>
                            <th class="num">{{ t('reports.suggested') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in lines" :key="row.sku">
                            <td>
                                <RouterLink :to="`/products/${row.sku}`" class="link"><bdi>{{ row.name }}</bdi></RouterLink>
                                <span class="block text-sm text-soft"><bdi>{{ row.sku }}</bdi></span>
                            </td>
                            <td class="num">{{ number(row.on_hand) }}</td>
                            <td class="num">{{ number(row.on_order) }}</td>
                            <td class="num">{{ number(row.per_week) }}</td>
                            <td><Badge :tone="row.days_left !== null && row.days_left <= 14 ? 'danger' : 'quiet'">{{ daysLeft(row) }}</Badge></td>
                            <td class="num font-semibold">{{ number(row.suggested) }} <bdi class="font-normal text-soft">{{ row.unit }}</bdi></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </ReportCard>
</template>
