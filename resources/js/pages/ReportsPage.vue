<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { query } from '../api';
import PageHeader from '../components/PageHeader.vue';
import AbcAnalysis from '../components/reports/AbcAnalysis.vue';
import BuyingNeeds from '../components/reports/BuyingNeeds.vue';
import StockAgeing from '../components/reports/StockAgeing.vue';
import StockValue from '../components/reports/StockValue.vue';
import TrialBalance from '../components/reports/TrialBalance.vue';
import Tabs from '../components/Tabs.vue';
import { t } from '../kit/i18n';

/** To add a report: write its component in components/reports, add it here and name it in reports.tabs (messages). */
const reports = { value: StockValue, buying: BuyingNeeds, abc: AbcAnalysis, ageing: StockAgeing, ledger: TrialBalance };

const route = useRoute();
const current = computed(() => (route.query.tab in reports ? route.query.tab : 'value'));
const tabs = computed(() => Object.keys(reports).map((key) => ({ key, label: t(`reports.tabs.${key}`), to: `/reports${query({ tab: key })}` })));
</script>

<template>
    <PageHeader :title="t('nav.reports')" :subtitle="t('reports.subtitle')" />
    <Tabs :tabs="tabs" :current="current" />
    <component :is="reports[current]" />
</template>
