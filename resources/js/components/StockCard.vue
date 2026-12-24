<script setup>
import { ref, watch } from 'vue';
import { api, query } from '../api';
import { number, t } from '../kit/i18n';
import { day } from '../labels';
import MovementType from './MovementType.vue';

/** The card of one product: every movement and the quantity left after it, newest first. */
const props = defineProps({ sku: { type: String, required: true }, warehouses: { type: Array, default: () => [] } });

const warehouse = ref('');
const card = ref(null);
const error = ref('');

async function load() {
    const { sku } = props;
    error.value = '';
    try {
        const response = await api.get(`/products/${encodeURIComponent(sku)}/card${query({ warehouse: warehouse.value })}`);
        if (sku === props.sku) card.value = response; // unless another product was opened in the meantime
    } catch (e) {
        error.value = e.message;
    }
}
watch(() => [props.sku, warehouse.value].join(), load, { immediate: true });

const signed = (change) => number(change, { signDisplay: 'exceptZero' });
</script>

<template>
    <section>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h3 class="text-lg font-semibold">{{ t('card.title') }}</h3>
            <select v-model="warehouse" class="input w-auto! py-1!" :aria-label="t('field.warehouse')">
                <option value="">{{ t('reports.allWarehouses') }}</option>
                <option v-for="code in warehouses" :key="code" :value="code">{{ code }}</option>
            </select>
        </div>

        <p v-if="error" class="text-danger" role="alert">{{ error }}</p>
        <p v-else-if="!card" class="text-soft">{{ t('common.loading') }}</p>
        <p v-else-if="!card.data.length" class="text-soft">{{ t('card.empty') }}</p>
        <div v-else class="max-h-96 overflow-auto">
            <table class="data-table max-sm:[&_td]:px-1 max-sm:[&_th]:px-1">
                <thead>
                    <tr>
                        <th>{{ t('field.date') }}</th>
                        <th>{{ t('field.type') }}</th>
                        <th class="num">{{ t('card.change') }}</th>
                        <th class="num">{{ t('field.balance') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="{ movement, change, balance } in card.data" :key="movement.id">
                        <td class="max-sm:whitespace-normal">{{ day(movement.occurred_at) }}</td>
                        <td>
                            <MovementType :type="movement.type" />
                            <span class="block text-sm text-soft"><bdi>{{ movement.reference }}</bdi></span>
                        </td>
                        <td class="num"><bdi dir="ltr">{{ signed(change) }}</bdi></td>
                        <td class="num font-semibold">{{ number(balance) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="card && card.total > card.data.length" class="mt-2 text-sm text-soft">{{ t('card.latest', { shown: card.data.length, n: card.total }) }}</p>
    </section>
</template>
