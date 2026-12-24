<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { api, query } from '../api';
import { auth } from '../auth';
import { money, number, t } from '../kit/i18n';
import RecordPicker from '../kit/RecordPicker.vue';
import { toast } from '../toast';
import FormActions from './FormActions.vue';
import FormField from './FormField.vue';

/** A new purchase order. With a supplier given, it starts from what the report says is needed from them. */
const props = defineProps({ supplier: { type: String, default: '' } });
const emit = defineEmits(['saved', 'cancel']);

let nextKey = 1;
const newLine = (values = {}) => ({ key: nextKey++, sku: '', name: '', quantity: 1, unit_cost: '', ...values });

const form = reactive({ supplier: props.supplier, warehouse: '', notes: '', lines: [newLine()] });
const supplierName = ref('');
const warehouses = ref([]);
const errors = ref({});
const saving = ref(false);

const total = computed(() => form.lines.reduce((sum, line) => sum + Number(line.quantity) * Number(line.unit_cost), 0));

onMounted(async () => {
    warehouses.value = (await api.get('/warehouses')).data.filter((warehouse) => warehouse.is_active);
    form.warehouse = warehouses.value[0]?.code ?? '';
    if (props.supplier) {
        supplierName.value = (await findSuppliers(props.supplier))[0]?.label ?? props.supplier;
        suggest();
    }
});

async function findSuppliers(term) {
    const { data } = await api.get(`/suppliers${query({ search: term })}`);
    return data.map((row) => ({ value: row.code, label: `${row.code} · ${row.name}` }));
}

async function findProducts(term) {
    const { data } = await api.get(`/products${query({ search: term, status: 'active' })}`);
    return data.map((row) => ({ value: row.sku, label: `${row.sku} · ${row.name}`, hint: `${number(row.quantity_on_hand)} ${row.unit}` }));
}

/** Fills the lines with what is needed from this supplier. */
async function suggest() {
    const { data } = await api.get(`/reports/buying-needs${query({ supplier: form.supplier })}`).catch(() => ({ data: [] }));
    if (!data.length) return toast.success(t('purchases.nothingNeeded'));
    form.lines = data.map((row) => newLine({ sku: row.sku, name: `${row.sku} · ${row.name}`, quantity: row.suggested, unit_cost: row.unit_cost ?? '' }));
}

/** A message about any field of a line; the API calls them "lines.0.quantity". */
const lineError = (index) => Object.entries(errors.value).find(([name]) => name.startsWith(`lines.${index}.`))?.[1][0];

async function save() {
    saving.value = true;
    errors.value = {};
    try {
        const lines = form.lines.map(({ sku, quantity, unit_cost }) => ({ sku, quantity: Number(quantity), unit_cost }));
        const { data } = await api.post('/purchase-orders', { ...form, lines });
        toast.success(t('purchases.created', { number: data.number }));
        emit('saved');
    } catch (e) {
        errors.value = e.errors ?? {};
        if (!Object.keys(errors.value).length) toast.error(e.message);
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <form class="space-y-4" novalidate @submit.prevent="save">
        <div class="grid gap-4 sm:grid-cols-2">
            <FormField :label="t('field.supplier')" name="supplier" :errors="errors">
                <RecordPicker v-model="form.supplier" :search="findSuppliers" :text="supplierName" />
            </FormField>
            <FormField :label="t('purchases.deliverTo')" name="warehouse" :errors="errors">
                <select v-model="form.warehouse" class="input">
                    <option v-for="warehouse in warehouses" :key="warehouse.code" :value="warehouse.code">{{ warehouse.code }} · {{ warehouse.name }}</option>
                </select>
            </FormField>
        </div>

        <fieldset>
            <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                <legend class="float-start font-semibold">{{ t('nav.products') }}</legend>
                <button v-if="auth.can('reports.view')" type="button" class="link disabled:opacity-50" :disabled="!form.supplier" @click="suggest">{{ t('purchases.suggest') }}</button>
            </div>
            <div v-for="(line, i) in form.lines" :key="line.key" class="mb-2">
                <div class="grid grid-cols-[1fr_1fr_auto] gap-2 sm:grid-cols-[1fr_6rem_7rem_auto]">
                    <div class="max-sm:col-span-3">
                        <RecordPicker v-model="line.sku" :search="findProducts" :text="line.name" :aria-label="t('field.product')" />
                    </div>
                    <input v-model="line.quantity" type="number" min="1" step="1" class="input" :aria-label="t('field.quantity')" />
                    <input v-model="line.unit_cost" inputmode="decimal" class="input" :placeholder="t('field.unitCost')" :aria-label="t('field.unitCost')" />
                    <button type="button" class="row-action-danger disabled:opacity-40" :disabled="form.lines.length === 1" :aria-label="t('purchases.removeLine')" @click="form.lines.splice(i, 1)">&times;</button>
                </div>
                <p v-if="lineError(i)" class="mt-1 text-sm text-danger" role="alert">{{ lineError(i) }}</p>
            </div>
            <p v-if="errors.lines" class="text-sm text-danger" role="alert">{{ errors.lines[0] }}</p>
            <div class="flex items-center justify-between">
                <button type="button" class="link" @click="form.lines.push(newLine())">+ {{ t('purchases.addLine') }}</button>
                <p>{{ t('common.total') }}: <strong class="tabular-nums">{{ money(total) }}</strong></p>
            </div>
        </fieldset>

        <FormField :label="t('purchases.notes')" name="notes" :errors="errors" optional>
            <input v-model="form.notes" dir="auto" maxlength="255" class="input" />
        </FormField>
        <FormActions :saving="saving" @cancel="emit('cancel')" />
    </form>
</template>
