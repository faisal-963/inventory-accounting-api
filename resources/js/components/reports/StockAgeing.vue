<script setup>
import { computed } from 'vue';
import { useReport } from '../../composables/useReport';
import { downloadCsv } from '../../csv';
import { money, t } from '../../kit/i18n';
import ReportCard from './ReportCard.vue';
import SplitBar from './SplitBar.vue';

/** How long the goods have been lying in the warehouse: old stock is money that stands still. */
const report = useReport(() => '/reports/stock-ageing');

/** [30, 60, 90] → "Up to 30 days", "31–60 days", "61–90 days", "Over 90 days" */
const groups = computed(() => {
    const ages = report.data.ages;
    return [
        t('reports.ageFirst', { to: ages[0] }),
        ...ages.slice(1).map((to, i) => t('reports.ageBetween', { from: ages[i] + 1, to })),
        t('reports.ageLast', { from: ages.at(-1) }),
    ];
});

// The older, the lighter; the oldest group is amber because it is the one to look at.
const colors = [
    ['var(--p)', 'var(--on-p)'],
    ['color-mix(in srgb, var(--p) 65%, var(--panel))', 'var(--on-p)'],
    ['color-mix(in srgb, var(--p) 35%, var(--panel))', 'var(--ink)'],
    ['var(--c)', 'var(--on-c)'],
];

const parts = computed(() => {
    const total = report.data.totals.reduce((sum, value) => sum + Number(value), 0);
    return report.data.totals.map((value, i) => ({ label: groups.value[i], note: money(value), percent: total ? (Number(value) / total) * 100 : 0, color: colors[i][0], on: colors[i][1] }));
});

const exportRows = () =>
    downloadCsv(
        t('reports.tabs.ageing'),
        [t('field.sku'), t('field.product'), ...groups.value, t('reports.oldest')],
        report.data.rows.map((row) => [row.sku, row.name, ...row.values, row.oldest_days]),
    );
</script>

<template>
    <ReportCard :title="t('reports.ageing')" :hint="t('reports.ageingHint')" :report="report" :empty="t('reports.noStock')" :is-empty="report.data?.rows.length === 0" @export="exportRows">
        <SplitBar :parts="parts" />
        <table class="data-table">
            <thead>
                <tr>
                    <th>{{ t('field.product') }}</th>
                    <th v-for="group in groups" :key="group" class="num">{{ group }}</th>
                    <th class="num">{{ t('reports.oldest') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in report.data.rows" :key="row.sku">
                    <td>
                        <RouterLink :to="`/products/${row.sku}`" class="link"><bdi>{{ row.name }}</bdi></RouterLink>
                        <span class="block text-sm text-soft"><bdi>{{ row.sku }}</bdi></span>
                    </td>
                    <td v-for="(value, i) in row.values" :key="i" class="num" :class="Number(value) ? (i === row.values.length - 1 ? 'font-semibold text-warn' : '') : 'text-soft'">{{ money(value) }}</td>
                    <td class="num">{{ row.oldest_days }}</td>
                </tr>
            </tbody>
        </table>
    </ReportCard>
</template>
