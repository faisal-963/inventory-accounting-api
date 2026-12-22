<script setup>
import { computed } from 'vue';
import { money, number, t } from '../kit/i18n';
import PieceStats from '../kit/PieceStats.vue';
import { day } from '../labels';
import Card from './Card.vue';
import CutBar, { tint } from './CutBar.vue';
import JournalLines from './JournalLines.vue';

/** What a movement did, as the API answered it: its cost, the batches it used or opened, and its journal entry. */
const props = defineProps({ movement: { type: Object, required: true } });

const resultStats = computed(() => {
    const { type, total_cost, quantity, consumed_batches: consumed = [], created_batches: created = [] } = props.movement;
    return [
        { label: t('field.cost'), value: money(total_cost), note: `${t(`movements.types.${type}`)} #${props.movement.id}` },
        { label: t('field.quantity'), value: number(Math.abs(quantity)), note: props.movement.sku },
        consumed.length ? { label: t('movements.batchesUsed'), value: number(consumed.length) } : { label: t('movements.batchesOpened'), value: number(created.length) },
    ];
});
const consumedPieces = computed(() =>
    (props.movement.consumed_batches ?? []).map((batch) => ({
        key: batch.batch_id,
        size: batch.quantity,
        text: number(batch.quantity),
        note: `@ ${money(batch.unit_cost)}`,
        title: t('batches.pieceLabel', { quantity: number(batch.quantity), cost: money(batch.unit_cost) }),
    })),
);
</script>

<template>
    <div class="land space-y-1">
        <PieceStats :stats="resultStats" />

        <Card v-if="consumedPieces.length" :title="t('movements.consumed')">
            <CutBar :pieces="consumedPieces" :label="t('movements.consumedLabel', { list: consumedPieces.map((piece) => piece.title).join(t('common.comma')) })" />
            <table class="data-table mt-3">
                <thead>
                    <tr>
                        <th>{{ t('batches.batch') }}</th>
                        <th>{{ t('batches.received') }}</th>
                        <th class="num">{{ t('field.quantity') }}</th>
                        <th class="num">{{ t('field.unitCost') }}</th>
                        <th class="num">{{ t('field.cost') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(batch, i) in movement.consumed_batches" :key="batch.batch_id">
                        <td><span class="me-2 inline-block h-3.5 w-3.5 align-[-2px]" :style="{ background: tint(i) }"></span><bdi>#{{ batch.batch_id }}</bdi></td>
                        <td>{{ day(batch.received_at) }}</td>
                        <td class="num">{{ number(batch.quantity) }}</td>
                        <td class="num">{{ money(batch.unit_cost) }}</td>
                        <td class="num">{{ money(batch.cost) }}</td>
                    </tr>
                </tbody>
            </table>
        </Card>

        <Card v-if="movement.created_batches?.length" :title="t('movements.opened')">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('batches.batch') }}</th>
                        <th>{{ t('batches.received') }}</th>
                        <th class="num">{{ t('field.quantity') }}</th>
                        <th class="num">{{ t('field.unitCost') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="batch in movement.created_batches" :key="batch.id">
                        <td><bdi>#{{ batch.id }}</bdi></td>
                        <td>{{ day(batch.received_at) }}</td>
                        <td class="num">{{ number(batch.quantity_received) }}</td>
                        <td class="num">{{ money(batch.unit_cost) }}</td>
                    </tr>
                </tbody>
            </table>
        </Card>

        <Card :title="t('movements.entry')">
            <JournalLines v-if="movement.journal_entry" :lines="movement.journal_entry.lines" />
            <p v-else class="text-soft">{{ t('movements.noEntry') }}</p>
        </Card>
    </div>
</template>
