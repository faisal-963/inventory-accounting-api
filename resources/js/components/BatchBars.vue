<script setup>
import { computed } from 'vue';
import { money, number, t } from '../kit/i18n';
import { day } from '../labels';
import CutBar, { tint } from './CutBar.vue';

/**
 * Open batches as one bar per warehouse, cut in the order FIFO consumes them: the piece at the inline
 * start (left in English, right in Arabic) is the next one out. Width = quantity left in the batch.
 */
const props = defineProps({ batches: { type: Array, required: true } });

const byWarehouse = computed(() => {
    const groups = {};
    for (const batch of props.batches) {
        (groups[batch.warehouse] ??= []).push(batch);
    }
    return Object.entries(groups).map(([warehouse, batches]) => {
        const pieces = batches.map((batch) => ({
            key: batch.id,
            size: batch.quantity_remaining,
            text: number(batch.quantity_remaining),
            note: `@ ${money(batch.unit_cost)}`,
            title: t('batches.pieceLabel', { quantity: number(batch.quantity_remaining), cost: money(batch.unit_cost) }),
        }));
        return {
            warehouse,
            batches,
            pieces,
            total: batches.reduce((sum, batch) => sum + batch.quantity_remaining, 0),
            label: t('batches.barLabel', { warehouse, list: pieces.map((piece) => piece.title).join(t('common.comma')) }),
        };
    });
});
</script>

<template>
    <p v-if="!batches.length" class="hatch p-8 text-center"><span class="hatch-label">{{ t('batches.none') }}</span></p>
    <section v-for="group in byWarehouse" :key="group.warehouse" class="mb-8 last:mb-0">
        <h4 class="mb-2 flex justify-between">
            <bdi class="font-semibold">{{ group.warehouse }}</bdi>
            <span class="text-soft">{{ t('batches.total', { n: group.total }) }}</span>
        </h4>

        <CutBar :pieces="group.pieces" :label="group.label" />
        <!-- The marker stands under the first piece; the arrow points the way the bar is consumed. -->
        <p class="mt-1 flex items-center gap-2 text-sm">
            <span class="border-s-2 border-piece ps-2 font-semibold">{{ t('batches.next') }}</span>
            <svg viewBox="0 0 40 10" class="h-2.5 w-10 text-soft rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M0 5h38M34 1l4 4-4 4" /></svg>
            <span class="text-soft">{{ t('batches.order') }}</span>
        </p>

        <div class="mt-2 overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('batches.batch') }}</th>
                        <th>{{ t('batches.received') }}</th>
                        <th class="num">{{ t('batches.left') }}</th>
                        <th class="num">{{ t('field.unitCost') }}</th>
                        <th class="num">{{ t('field.value') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(batch, i) in group.batches" :key="batch.id" :class="i ? '' : 'font-semibold'">
                        <td>
                            <span class="me-2 inline-block h-3.5 w-3.5 align-[-2px]" :style="{ background: tint(i) }"></span>
                            <bdi>#{{ batch.id }}</bdi>
                        </td>
                        <td>{{ day(batch.received_at) }}</td>
                        <td class="num" style="direction: inherit">{{ t('batches.leftOf', { left: number(batch.quantity_remaining), received: number(batch.quantity_received) }) }}</td>
                        <td class="num">{{ money(batch.unit_cost) }}</td>
                        <td class="num">{{ money(batch.remaining_value) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
