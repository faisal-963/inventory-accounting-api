<script setup>
import { useReport } from '../../composables/useReport';
import { downloadCsv } from '../../csv';
import { money, t } from '../../kit/i18n';
import { accountName } from '../../labels';
import AccountName from '../AccountName.vue';
import Badge from '../Badge.vue';
import ReportCard from './ReportCard.vue';

const report = useReport(() => '/reports/trial-balance');

const exportRows = () =>
    downloadCsv(
        t('reports.trialBalance'),
        [t('field.code'), t('field.account'), t('field.type'), t('field.debit'), t('field.credit'), t('field.balance')],
        report.data.rows.map((row) => [row.account, accountName(row.account, row.name), t(`accounts.types.${row.type}`), row.debit, row.credit, row.balance]),
    );
</script>

<template>
    <ReportCard :title="t('reports.trialBalance')" :report="report" :empty="t('reports.noEntries')" :is-empty="report.data?.rows.length === 0" @export="exportRows">
        <template #filters>
            <Badge v-if="report.data?.rows.length" :tone="report.data.balanced ? 'good' : 'danger'">{{ report.data.balanced ? `✓ ${t('reports.balanced')}` : `✗ ${t('reports.unbalanced')}` }}</Badge>
        </template>
        <table class="data-table">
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
                <tr v-for="row in report.data.rows" :key="row.account">
                    <td><AccountName :code="row.account" :name="row.name" /></td>
                    <td class="text-soft">{{ t(`accounts.types.${row.type}`) }}</td>
                    <td class="num">{{ money(row.debit) }}</td>
                    <td class="num">{{ money(row.credit) }}</td>
                    <td class="num">{{ money(row.balance) }}</td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="font-bold">
                    <td colspan="2">{{ t('common.total') }}</td>
                    <td class="num">{{ money(report.data.total_debit) }}</td>
                    <td class="num">{{ money(report.data.total_credit) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </ReportCard>
</template>
