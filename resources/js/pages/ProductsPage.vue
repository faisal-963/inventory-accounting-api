<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api, query } from '../api';
import { auth } from '../auth';
import { toast } from '../toast';
import { useForm } from '../composables/useForm';
import { useNewFromUrl } from '../composables/useNewFromUrl';
import Badge from '../components/Badge.vue';
import BatchBars from '../components/BatchBars.vue';
import Card from '../components/Card.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import EmptyState from '../components/EmptyState.vue';
import FormActions from '../components/FormActions.vue';
import FormField from '../components/FormField.vue';
import Hint from '../components/Hint.vue';
import Modal from '../components/Modal.vue';
import PageHeader from '../components/PageHeader.vue';
import Pagination from '../components/Pagination.vue';
import SearchInput from '../components/SearchInput.vue';
import StockCard from '../components/StockCard.vue';
import { money, number, t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';
import PieceStats from '../kit/PieceStats.vue';
import { stockAlerts } from '../stockAlerts';

const route = useRoute();
const router = useRouter();
const canManage = auth.can('products.manage');

// ---- List: server-side filters and pagination (25 per page) ----
const products = ref([]);
const meta = ref(null);
const categories = ref([]);
const loading = ref(true);
const loadError = ref('');
const page = ref(1);
// Other pages link to a filtered list: ?category=3 from Categories, ?low_stock=1 from the dashboard.
const filtersFromUrl = () => ({ search: '', category_id: route.query.category ?? '', status: '', low_stock: Boolean(route.query.low_stock) });
const filters = reactive(filtersFromUrl());
watch(
    () => [route.query.category, route.query.low_stock].join(),
    () => route.name === 'products' && Object.assign(filters, filtersFromUrl()),
);
const hasFilters = computed(() => Boolean(filters.search || filters.category_id || filters.status || filters.low_stock));
let latestRequest = 0;

async function load() {
    const requestId = ++latestRequest;
    loading.value = true;
    loadError.value = '';
    try {
        const response = await api.get(`/products${query({ ...filters, page: page.value })}`);
        if (requestId !== latestRequest) return; // a newer filter change already started; ignore this answer
        products.value = response.data;
        meta.value = response.meta;
    } catch (e) {
        if (requestId !== latestRequest) return;
        loadError.value = e.message;
    } finally {
        if (requestId === latestRequest) loading.value = false;
    }
}

async function loadWarehouses() {
    if (auth.can('warehouses.view')) warehouses.value = (await api.get('/warehouses').catch(() => ({ data: [] }))).data.map((warehouse) => warehouse.code);
}

async function loadCategories() {
    // Only feeds the filter and the form's select; the page still works without it.
    categories.value = (await api.get('/categories').catch(() => ({ data: [] }))).data;
}

watch(filters, () => {
    page.value = 1;
    load();
});

function goTo(next) {
    page.value = next;
    load();
}

function clearFilters() {
    Object.assign(filters, { search: '', category_id: '', status: '', low_stock: false });
    router.replace({ query: {} });
}

// ---- Details drawer: /products/:sku shows the product and its open FIFO batches ----
const selected = ref(null);
const batches = ref([]);
const batchesLoading = ref(false);
const warehouses = ref([]); // codes, for the filter of the product card
const sku = (value) => encodeURIComponent(value);

async function loadDetails(value) {
    batches.value = [];
    selected.value = null;
    if (!value) return;

    // Use the row from the current page if it is there; otherwise ask the API (deep link, other page).
    selected.value = products.value.find((p) => p.sku === value) ?? { sku: value };
    if (!selected.value.id) {
        selected.value = (await api.get(`/products/${sku(value)}`).catch(() => null))?.data ?? selected.value;
    }

    if (!auth.can('stock.view')) return;
    batchesLoading.value = true;
    try {
        batches.value = (await api.get(`/products/${sku(value)}/batches`)).data;
    } catch (e) {
        toast.error(e.message);
    } finally {
        batchesLoading.value = false;
    }
}

function closeDetails() {
    router.push({ name: 'products', query: route.query });
}

onMounted(async () => {
    loadCategories();
    loadWarehouses();
    await load();
    loadDetails(route.params.sku);
});

watch(() => route.params.sku, loadDetails);

// ---- Create / edit ----
const form = useForm({ sku: '', name: '', unit: 'pcs', category_id: '', reorder_level: 0, is_active: true });
const formOpen = ref(false);
const editing = ref(null);
const savedSku = ref(''); // the row that lands after saving

function openForm(product = null) {
    editing.value = product;
    form.reset(
        product
            ? {
                  sku: product.sku,
                  name: product.name,
                  unit: product.unit ?? '',
                  category_id: product.category?.id ?? '',
                  reorder_level: product.reorder_level ?? 0,
                  is_active: product.is_active !== false,
              }
            : {},
    );
    formOpen.value = true;
}
useNewFromUrl(canManage, openForm);

// The select uses '' for "no category"; the API expects null.
function payload(data) {
    return { ...data, category_id: data.category_id || null, reorder_level: Number(data.reorder_level) || 0 };
}

async function save() {
    const oldSku = editing.value?.sku;
    const saved = await form.submit((data) => (editing.value ? api.put(`/products/${sku(oldSku)}`, payload(data)) : api.post('/products', payload(data))));
    if (!saved) return;

    savedSku.value = form.fields.sku;
    toast.success(t(editing.value ? 'products.updated' : 'products.created', { sku: form.fields.sku }));
    formOpen.value = false;
    stockAlerts.refresh(); // the reorder level may have changed
    await load();
    if (oldSku && route.params.sku === oldSku && form.fields.sku !== oldSku) router.replace({ name: 'products', params: { sku: form.fields.sku }, query: route.query });
    else if (route.params.sku) loadDetails(route.params.sku);
}

// ---- Delete (409 once the product has movements: "deactivate it instead") ----
const deleting = ref(null);

function deleted() {
    toast.success(t('products.deleted', { sku: deleting.value.sku }));
    stockAlerts.refresh();
    if (route.params.sku === deleting.value.sku) closeDetails();
    if (products.value.length === 1 && page.value > 1) page.value--;
    load();
}

const detailStats = computed(() => [
    { label: t('field.onHand'), value: number(selected.value.quantity_on_hand ?? 0), note: selected.value.unit },
    { label: t('field.value'), value: money(selected.value.stock_value ?? 0) },
    { label: t('field.reorderAt'), value: selected.value.reorder_level ? number(selected.value.reorder_level) : '—' },
]);

/** Stock as a share of the reorder level: full once there is enough. */
const levelPercent = (product) => Math.min((product.quantity_on_hand / product.reorder_level) * 100, 100);
</script>

<template>
    <PageHeader :title="t('nav.products')" :subtitle="t('products.subtitle')">
        <button v-if="canManage" class="btn" @click="openForm()">{{ t('products.new') }}</button>
    </PageHeader>

    <Hint v-if="auth.can('stock.view')" id="batches">{{ t('products.tip') }}</Hint>

    <div class="mb-3 flex flex-wrap items-center gap-2">
        <SearchInput v-model="filters.search" :placeholder="t('products.search')" class="max-w-xs" />
        <select v-model="filters.category_id" class="input w-auto!" :aria-label="t('field.category')">
            <option value="">{{ t('products.allCategories') }}</option>
            <option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
        </select>
        <select v-model="filters.status" class="input w-auto!" :aria-label="t('field.status')">
            <option value="">{{ t('common.allStatuses') }}</option>
            <option value="active">{{ t('common.active') }}</option>
            <option value="inactive">{{ t('common.inactive') }}</option>
        </select>
        <label class="flex cursor-pointer items-center gap-2 px-2 py-2">
            <input v-model="filters.low_stock" type="checkbox" class="h-4 w-4 accent-act" />
            {{ t('products.lowOnly') }}
        </label>
        <button v-if="hasFilters" class="row-action" @click="clearFilters">{{ t('common.clearFilters') }}</button>
    </div>

    <Card>
        <EmptyState v-if="loadError" error :title="t('products.loadFailed')" :message="loadError">
            <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !products.length" :title="hasFilters ? t('products.noMatch') : t('products.empty')">
            <button v-if="hasFilters" class="btn-secondary" @click="clearFilters">{{ t('common.clearFilters') }}</button>
            <button v-else-if="canManage" class="btn" @click="openForm()">{{ t('products.new') }}</button>
        </EmptyState>
        <table v-else class="data-table" :class="loading ? 'opacity-60' : ''">
            <thead>
                <tr>
                    <th>{{ t('field.product') }}</th>
                    <th class="num">{{ t('field.onHand') }}</th>
                    <th class="w-1/4 min-w-36">{{ t('field.reorderLevel') }}</th>
                    <th>{{ t('field.category') }}</th>
                    <th class="num">{{ t('field.value') }}</th>
                    <th>{{ t('field.status') }}</th>
                    <th><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && !products.length"><td colspan="7" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="product in products" :key="product.id" :class="[product.is_active ? '' : 'text-soft', product.sku === savedSku ? 'land' : '', product.sku === route.params.sku ? 'bg-piece/10' : '']">
                    <td>
                        <RouterLink :to="{ name: 'products', params: { sku: product.sku }, query: route.query }" class="link"><bdi>{{ product.name }}</bdi></RouterLink>
                        <span class="block text-sm text-soft"><bdi>{{ product.sku }}</bdi></span>
                    </td>
                    <td class="num font-semibold">{{ number(product.quantity_on_hand ?? 0) }}</td>
                    <td>
                        <span v-if="product.reorder_level" class="flex items-center gap-2">
                            <PieceBar
                                class="h-3! flex-1"
                                :percent="levelPercent(product)"
                                :color="product.is_low_stock ? 'var(--warn)' : undefined"
                                :label="t('dashboard.levelLabel', { name: product.name, quantity: product.quantity_on_hand, level: product.reorder_level })"
                            />
                            <bdi dir="ltr" class="min-w-14 text-soft tabular-nums">{{ number(product.reorder_level) }} {{ product.unit }}</bdi>
                        </span>
                        <span v-else class="text-soft">—</span>
                    </td>
                    <td class="text-soft"><bdi>{{ product.category?.name ?? '—' }}</bdi></td>
                    <td class="num">{{ money(product.stock_value ?? 0) }}</td>
                    <td>
                        <Badge v-if="!product.is_active">{{ t('common.inactive') }}</Badge>
                        <Badge v-else-if="product.is_low_stock" tone="warn">{{ t('products.low') }}</Badge>
                        <Badge v-else tone="good">{{ t('common.active') }}</Badge>
                    </td>
                    <td class="text-end">
                        <RouterLink :to="{ name: 'products', params: { sku: product.sku }, query: route.query }" class="row-action">{{ t('products.batches') }}</RouterLink>
                        <template v-if="canManage">
                            <button class="row-action" @click="openForm(product)">{{ t('common.edit') }}</button>
                            <button class="row-action-danger" @click="deleting = product">{{ t('common.delete') }}</button>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>
        <Pagination v-if="!loadError" :meta="meta" @change="goTo" />
    </Card>

    <!-- Details drawer, opened by the /products/:sku route -->
    <Modal :open="Boolean(route.params.sku)" drawer :title="selected?.name ?? route.params.sku" @close="closeDetails">
        <EmptyState v-if="selected && !selected.id && !batchesLoading" error :title="t('products.notFound', { sku: route.params.sku })" />
        <div v-else-if="selected?.id" class="space-y-6">
            <p class="-mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-soft">
                <bdi>{{ selected.sku }}</bdi>
                <bdi v-if="selected.category">{{ selected.category.name }}</bdi>
                <Badge v-if="!selected.is_active">{{ t('common.inactive') }}</Badge>
                <Badge v-if="selected.is_low_stock" tone="warn">{{ t('products.low') }}</Badge>
            </p>

            <!-- On a white panel the pieces need their own ground to be seen as one bar. -->
            <div class="bg-paper p-1"><PieceStats :stats="detailStats" /></div>

            <section>
                <h3 class="mb-3 text-lg font-semibold">{{ t('batches.title') }}</h3>
                <p v-if="!auth.can('stock.view')" class="text-soft">{{ t('products.noBatchAccess') }}</p>
                <p v-else-if="batchesLoading" class="text-soft">{{ t('batches.loading') }}</p>
                <BatchBars v-else :batches="batches" />
            </section>

            <StockCard v-if="auth.can('stock.view')" :sku="selected.sku" :warehouses="warehouses" />

            <div class="flex flex-wrap gap-2 border-t border-line pt-4">
                <RouterLink v-if="auth.can('stock.receive') && selected.is_active" :to="{ name: 'movements', query: { record: 'receipts', sku: selected.sku } }" class="btn">{{ t('movements.kinds.receipts.action') }}</RouterLink>
                <RouterLink v-if="auth.can('stock.issue') && batches.length" :to="{ name: 'movements', query: { record: 'issues', sku: selected.sku } }" class="btn-secondary">{{ t('movements.kinds.issues.action') }}</RouterLink>
                <RouterLink :to="{ name: 'movements', query: { sku: selected.sku } }" class="btn-secondary">{{ t('nav.movements') }}</RouterLink>
                <button v-if="canManage" class="btn-secondary" @click="openForm(selected)">{{ t('common.edit') }}</button>
            </div>
        </div>
    </Modal>

    <Modal :open="formOpen" :title="editing ? t('products.edit', { sku: editing.sku }) : t('products.new')" wide @close="formOpen = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField :label="t('field.sku')" name="sku" :errors="form.errors" :hint="editing?.has_movements ? t('products.skuLocked') : ''">
                <input v-model="form.fields.sku" class="input input-code" maxlength="50" placeholder="BOLT-M8" :disabled="editing?.has_movements" />
            </FormField>
            <FormField :label="t('field.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" dir="auto" class="input" maxlength="255" />
            </FormField>
            <FormField :label="t('field.unit')" name="unit" :errors="form.errors" :hint="t('products.unitHint')">
                <input v-model="form.fields.unit" class="input" maxlength="20" />
            </FormField>
            <FormField :label="t('field.category')" name="category_id" :errors="form.errors" optional>
                <select v-model="form.fields.category_id" class="input">
                    <option value="">{{ t('products.noCategory') }}</option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option>
                </select>
            </FormField>
            <FormField :label="t('field.reorderLevel')" name="reorder_level" :errors="form.errors" :hint="t('products.reorderHint')">
                <input v-model="form.fields.reorder_level" type="number" min="0" step="1" class="input" />
            </FormField>
            <label class="flex items-center gap-2 self-center">
                <input v-model="form.fields.is_active" type="checkbox" class="h-4 w-4 shrink-0 accent-act" />
                {{ t('products.activeLabel') }}
            </label>
            <FormActions class="sm:col-span-2" :saving="form.saving" @cancel="formOpen = false" />
        </form>
    </Modal>

    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('products.deleteTitle')"
        :message="t('products.deleteText', { sku: deleting?.sku, name: deleting?.name })"
        :action="() => api.del(`/products/${sku(deleting.sku)}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
