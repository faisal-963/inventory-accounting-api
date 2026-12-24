<script setup>
import { computed } from 'vue';
import { useReport } from '../../composables/useReport';
import { downloadCsv } from '../../csv';
import { money, number, t } from '../../kit/i18n';
import PieceBar from '../../kit/PieceBar.vue';
import ReportCard from './ReportCard.vue';
import SplitBar from './SplitBar.vue';

/** Which few products make most of the turnover (A), and which many make little (C). */
const report = useReport(() => '/reports/abc');

const colors = { A: ['var(--a)', 'var(--on-a)'], B: ['var(--d)', 'var(--on-d)'], C: ['var(--c)', 'var(--on-c)'] };

const parts = computed(() =>
    report.data.classes.map(({ class: name, products, share }) => ({
        label: t('reports.class', { name }),
        note: t('reports.productCount', { n: products }),
        percent: share,
        color: colors[name][0],
        on: colors[name][1],
    })),
);

const exportRows = () =>
    downloadCsv(
        t('reports.tabs.abc'),
        [t('reports.classShort'), t('field.sku'), t('field.product'), t('field.quantity'), t('reports.issuedValue'), t('reports.share'), t('reports.cumulative')],
        report.data.rows.map((row) => [row.class, row.sku, row.name, row.quantity, row.value, row.share, row.cumulative]),
    );
</script>

<template>
    <ReportCard :title="t('reports.abc')" :hint="t('reports.abcHint')" :report="report" :empty="t('reports.abcEmpty')" :is-empty="report.data?.rows.length === 0" @export="exportRows">
        <SplitBar :parts="parts" />
        <table class="data-table">
            <thead>
                <tr>
                    <th>{{ t('reports.classShort') }}</th>
                    <th>{{ t('field.product') }}</th>
                    <th class="num">{{ t('field.quantity') }}</th>
                    <th class="num">{{ t('reports.issuedValue') }}</th>
                    <th class="num">{{ t('reports.share') }}</th>
                    <th class="w-1/4 min-w-32">{{ t('reports.cumulative') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in report.data.rows" :key="row.sku">
                    <td><span class="inline-block w-7 text-center font-bold" :style="{ background: colors[row.class][0], color: colors[row.class][1] }">{{ row.class }}</span></td>
                    <td>
                        <RouterLink :to="`/products/${row.sku}`" class="link"><bdi>{{ row.name }}</bdi></RouterLink>
                        <span class="block text-sm text-soft"><bdi>{{ row.sku }}</bdi></span>
                    </td>
                    <td class="num">{{ number(row.quantity) }}</td>
                    <td class="num">{{ money(row.value) }}</td>
                    <td class="num">{{ row.share }}%</td>
                    <td><PieceBar :percent="row.cumulative" :color="colors[row.class][0]" :label="`${row.cumulative}%`" class="h-3!" /></td>
                </tr>
            </tbody>
        </table>
    </ReportCard>
</template>
