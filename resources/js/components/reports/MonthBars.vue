<script setup>
import { computed } from 'vue';
import { date, money, number, t } from '../../kit/i18n';

/** The value of the stock at the end of each month, with what came in and went out. `months` as the API sends them. */
const props = defineProps({ months: { type: Array, required: true } });

const largest = computed(() => Math.max(...props.months.map((month) => Number(month.value)), 1)); // never 0: it divides
const height = (month) => (Math.max(Number(month.value), 0) / largest.value) * 100;
const name = (month) => date(`${month.month}-01`, { month: 'short' });
const short = (value) => number(value, { notation: 'compact', maximumFractionDigits: 1 });
</script>

<template>
    <div class="flex gap-2 sm:gap-4">
        <div v-for="month in months" :key="month.month" class="min-w-0 flex-1 text-center">
            <p class="font-semibold tabular-nums" :title="money(month.value)">{{ short(month.value) }}</p>
            <div class="mt-1 flex h-36 flex-col gap-1" aria-hidden="true">
                <span v-if="height(month) < 100" class="hatch flex-1"></span>
                <span v-if="height(month) > 0" class="min-h-1 bg-piece" :style="{ height: `${height(month)}%` }"></span>
            </div>
            <p class="mt-1 truncate text-sm">{{ name(month) }}</p>
            <p class="text-sm text-soft"><bdi dir="ltr" :title="t('reports.cameIn')">+{{ short(month.in) }}</bdi> <bdi dir="ltr" :title="t('reports.wentOut')">−{{ short(month.out) }}</bdi></p>
        </div>
    </div>
</template>
