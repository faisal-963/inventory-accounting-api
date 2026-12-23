<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, query } from '../api';
import { auth } from '../auth';
import Card from '../components/Card.vue';
import FormField from '../components/FormField.vue';
import Hint from '../components/Hint.vue';
import MovementHistory from '../components/MovementHistory.vue';
import MovementResult from '../components/MovementResult.vue';
import MovementType from '../components/MovementType.vue';
import PageHeader from '../components/PageHeader.vue';
import { number, t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';
import RecordPicker from '../kit/RecordPicker.vue';
import { stockAlerts } from '../stockAlerts';
import { toast } from '../toast';

const route = useRoute();

// One form for the four kinds of movement; the fields shown depend on the kind.
// `key` is the endpoint (POST /stock/receipts), `type` what the API calls the saved movement.
const kinds = [
    { key: 'receipts', type: 'receipt', permission: 'stock.receive' },
    { key: 'issues', type: 'issue', permission: 'stock.issue' },
    { key: 'transfers', type: 'transfer', permission: 'stock.transfer' },
    { key: 'adjustments', type: 'adjustment', permission: 'stock.adjust' },
].filter((option) => auth.can(option.permission));

const kind = ref(kinds[0]?.key);
const product = ref(null); // the chosen product; form.sku is what gets sent
const warehouses = ref([]);
const result = ref(null);
const resultPanel = ref(null);
const productField = ref(null);
const history = ref(null);
const errors = ref({});
const message = ref('');
const saving = ref(false);

const form = reactive({ sku: '', warehouse: '', to_warehouse: '', supplier: '', quantity: 1, unit_cost: '', reference: '', occurred_at: '' });

const needsUnitCost = computed(() => kind.value === 'receipts' || (kind.value === 'adjustments' && Number(form.quantity) > 0));

// Inactive products and warehouses cannot take in new stock, but what they still hold can be issued or moved out.
const activeOnly = (rows) => rows.filter((row) => row.is_active);
const warehouseOptions = computed(() => (kind.value === 'receipts' ? activeOnly(warehouses.value) : warehouses.value));
const destinationOptions = computed(() => activeOnly(warehouses.value));

// ---- Products and suppliers are searched on the server, so a catalogue of any size stays quick ----
const productLabel = ({ sku, name }) => `${sku} · ${name}`;

async function findProducts(term) {
    const { data } = await api.get(`/products${query({ search: term, status: kind.value === 'receipts' ? 'active' : '' })}`);
    return data.map((row) => ({ value: row.sku, label: productLabel(row), hint: `${number(row.quantity_on_hand)} ${row.unit}`, product: row }));
}

async function findSuppliers(term) {
    const { data } = await api.get(`/suppliers${query({ search: term })}`);
    return data.map((row) => ({ value: row.code, label: `${row.code} · ${row.name}` }));
}

function chooseProduct(row) {
    product.value = row;
    form.sku = row?.sku ?? '';
}

// Switching kind clears the last answer. A receipt cannot use an inactive product or warehouse, so those are dropped.
watch(kind, () => {
    result.value = null;
    errors.value = {};
    message.value = '';
    if (kind.value === 'receipts' && product.value && !product.value.is_active) chooseProduct(null);
    if (!warehouseOptions.value.some((warehouse) => warehouse.code === form.warehouse)) form.warehouse = warehouseOptions.value[0]?.code ?? '';
});

/** Links elsewhere in the app can prepare the form: /movements?record=receipts&sku=GLS-4MM */
async function prepareFromUrl() {
    const { record, sku } = route.query;
    if (kinds.some((option) => option.key === record)) kind.value = record;
    if (!record) return;
    if (sku) chooseProduct((await api.get(`/products/${encodeURIComponent(sku)}`).catch(() => null))?.data);
    productField.value?.focus();
}
watch(() => [route.query.record, route.query.sku].join(), prepareFromUrl);

// ---- How much can leave the chosen warehouse: the open batches of the product, summed per warehouse ----
const stock = ref(null); // { MAIN: 14, WS2: 5 }, null while loading

async function loadStock() {
    stock.value = null;
    const sku = form.sku;
    if (!sku || kind.value === 'receipts') return;
    const batches = (await api.get(`/products/${encodeURIComponent(sku)}/batches`).catch(() => null))?.data;
    if (!batches || sku !== form.sku) return; // another product was chosen in the meantime
    const totals = {};
    for (const batch of batches) totals[batch.warehouse] = (totals[batch.warehouse] ?? 0) + batch.quantity_remaining;
    stock.value = totals;
}
watch(() => [form.sku, kind.value === 'receipts'].join(), loadStock);

const available = computed(() => stock.value?.[form.warehouse] ?? 0);
/** Units this movement would take out; a positive adjustment takes nothing. */
const leaving = computed(() => {
    const quantity = Number(form.quantity) || 0;
    return kind.value === 'adjustments' ? Math.max(-quantity, 0) : Math.max(quantity, 0);
});
const missing = computed(() => Math.max(leaving.value - available.value, 0));
const elsewhere = computed(() =>
    Object.entries(stock.value ?? {})
        .filter(([code]) => code !== form.warehouse)
        .map(([code, quantity]) => `${code} ${number(quantity)}`)
        .join(t('common.comma')),
);

onMounted(async () => {
    if (!kinds.length) return; // read-only role: no form to fill

    warehouses.value = (await api.get('/warehouses')).data;
    form.warehouse = warehouseOptions.value[0]?.code ?? '';
    form.to_warehouse = destinationOptions.value.find((warehouse) => warehouse.code !== form.warehouse)?.code ?? '';
    await nextTick();
    prepareFromUrl();
    productField.value?.focus();
});

/** The user's own calendar day, "2026-12-22" (toISOString would give the day in UTC). */
const today = () => new Date().toLocaleDateString('en-CA');

// ---- Saving ----
function payload() {
    const data = { sku: form.sku, warehouse: form.warehouse, quantity: Number(form.quantity) };
    if (kind.value === 'transfers') data.to_warehouse = form.to_warehouse;
    if (kind.value === 'receipts' && form.supplier) data.supplier = form.supplier;
    if (needsUnitCost.value) data.unit_cost = form.unit_cost;
    if (form.reference) data.reference = form.reference;
    if (form.occurred_at) data.occurred_at = form.occurred_at;
    return data;
}

async function submit() {
    saving.value = true;
    errors.value = {};
    message.value = '';
    try {
        result.value = (await api.post(`/stock/${kind.value}`, payload())).data;
        toast.success(t('movements.recorded', { type: t(`movements.types.${result.value.type}`), id: `#${result.value.id}` }));
        form.quantity = 1; // so that pressing Enter again cannot repeat the same quantity by accident
        form.reference = '';
        history.value.refresh();
        loadStock();
        stockAlerts.refresh();
        await nextTick();
        resultPanel.value?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    } catch (e) {
        errors.value = e.errors ?? {};
        message.value = e.message;
        result.value = null;
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <PageHeader :title="t('nav.movements')" :subtitle="t('movements.subtitle')" />

    <p v-if="!kinds.length" class="mb-4 border-s-[6px] border-line bg-panel px-4 py-2">{{ t('movements.readOnly') }}</p>

    <template v-else>
        <Hint v-if="auth.can('stock.issue')" id="fifo">{{ t('movements.tip') }}</Hint>

        <!-- The switch: four pieces of one bar. Real radio buttons, so the arrow keys move between them. -->
        <fieldset class="pieces flex-wrap sm:flex-nowrap">
            <legend class="sr-only">{{ t('movements.choose') }}</legend>
            <label
                v-for="option in kinds"
                :key="option.key"
                class="relative flex flex-1 basis-[45%] cursor-pointer flex-col px-4 py-3 transition-colors has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-act sm:basis-0"
                :class="kind === option.key ? 'bg-act text-on-act' : 'bg-panel hover:text-act'"
            >
                <input v-model="kind" type="radio" name="kind" :value="option.key" class="sr-only" />
                <span class="flex items-center gap-2 text-lg font-bold"><MovementType :type="option.type" icon-only />{{ t(`movements.kinds.${option.key}.action`) }}</span>
                <span class="hidden text-sm lg:block" :class="kind === option.key ? 'opacity-90' : 'text-soft'">{{ t(`movements.kinds.${option.key}.hint`) }}</span>
            </label>
        </fieldset>
        <p class="mt-2 text-soft lg:hidden">{{ t(`movements.kinds.${kind}.hint`) }}</p>

        <div class="mt-4 grid items-start gap-4 xl:grid-cols-2">
            <Card>
                <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <FormField :label="t('field.product')" name="sku" :errors="errors" class="sm:col-span-2">
                        <RecordPicker ref="productField" v-model="form.sku" :search="findProducts" :text="product ? productLabel(product) : ''" :placeholder="t('movements.findProduct')" required @choose="product = $event.product" />
                    </FormField>

                    <FormField :label="kind === 'transfers' ? t('movements.fromWarehouse') : t('field.warehouse')" name="warehouse" :errors="errors">
                        <select v-model="form.warehouse" class="input" required>
                            <option v-for="warehouse in warehouseOptions" :key="warehouse.code" :value="warehouse.code">{{ warehouse.code }} · {{ warehouse.name }}</option>
                        </select>
                    </FormField>

                    <FormField v-if="kind === 'receipts' && auth.can('suppliers.view')" :label="t('field.supplier')" name="supplier" :errors="errors" optional>
                        <RecordPicker v-model="form.supplier" :search="findSuppliers" :none="t('common.none')" />
                    </FormField>

                    <FormField v-if="kind === 'transfers'" :label="t('movements.toWarehouse')" name="to_warehouse" :errors="errors">
                        <select v-model="form.to_warehouse" class="input">
                            <option v-for="warehouse in destinationOptions" :key="warehouse.code" :value="warehouse.code">{{ warehouse.code }} · {{ warehouse.name }}</option>
                        </select>
                    </FormField>

                    <FormField
                        :label="kind === 'adjustments' ? t('movements.quantitySigned') : t('field.quantity')"
                        name="quantity"
                        :class="kind === 'transfers' ? 'sm:col-span-2' : ''"
                        :errors="errors"
                        :hint="kind === 'adjustments' ? t('movements.signedHint') : ''"
                    >
                        <input v-model="form.quantity" type="number" step="1" class="input" />
                    </FormField>

                    <!-- What is there now, cut at the quantity that would leave; the hatch is what stays. -->
                    <div v-if="kind !== 'receipts' && stock" class="sm:col-span-2" aria-live="polite">
                        <p class="mb-1 flex flex-wrap justify-between gap-x-4">
                            <span v-if="available">{{ t('movements.available', { warehouse: form.warehouse }) }}: <bdi class="font-bold tabular-nums">{{ number(available) }}</bdi></span>
                            <strong v-else class="text-danger">{{ t('movements.availableNone', { warehouse: form.warehouse }) }}</strong>
                            <strong v-if="available && missing" class="text-danger">{{ t('movements.notEnough', { n: missing }) }}</strong>
                            <span v-else-if="available && leaving" class="text-soft">{{ t('movements.leftAfter', { n: available - leaving }) }}</span>
                        </p>
                        <PieceBar :percent="available ? (leaving / available) * 100 : 0" :color="missing ? 'var(--danger)' : undefined" />
                        <p v-if="elsewhere" class="mt-1 text-sm text-soft">{{ t('movements.elsewhere', { list: elsewhere }) }}</p>
                    </div>

                    <FormField v-if="needsUnitCost" :label="t('field.unitCost')" name="unit_cost" :errors="errors" :hint="t('movements.costExample')">
                        <input v-model="form.unit_cost" inputmode="decimal" class="input" />
                    </FormField>

                    <FormField :label="t('field.date')" name="occurred_at" :errors="errors" :hint="t('movements.dateHint')" optional>
                        <input v-model="form.occurred_at" type="date" :max="today()" class="input" />
                    </FormField>

                    <FormField :label="t('field.reference')" name="reference" :errors="errors" optional>
                        <input v-model="form.reference" maxlength="100" class="input" />
                    </FormField>

                    <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                        <button :disabled="saving" class="btn">{{ saving ? t('common.saving') : t(`movements.kinds.${kind}.record`) }}</button>
                        <span v-if="message && !Object.keys(errors).length" class="text-danger" role="alert">{{ message }}</span>
                    </div>
                </form>
            </Card>

            <div ref="resultPanel" class="scroll-mt-4 self-stretch">
                <!-- The key restarts the landing motion for every new movement. -->
                <MovementResult v-if="result" :key="result.id" :movement="result" />
                <div v-else class="hatch flex h-full min-h-64 items-center justify-center p-6 text-center">
                    <span class="hatch-label">{{ t('movements.resultEmpty') }}</span>
                </div>
            </div>
        </div>
    </template>

    <MovementHistory ref="history" :highlight="result?.id" class="mt-4" />
</template>
