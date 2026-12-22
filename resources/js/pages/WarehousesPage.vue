<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import { toast } from '../toast';
import { useForm } from '../composables/useForm';
import { useNewFromUrl } from '../composables/useNewFromUrl';
import Badge from '../components/Badge.vue';
import Card from '../components/Card.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import EmptyState from '../components/EmptyState.vue';
import FormActions from '../components/FormActions.vue';
import FormField from '../components/FormField.vue';
import Modal from '../components/Modal.vue';
import PageHeader from '../components/PageHeader.vue';
import SearchInput from '../components/SearchInput.vue';
import { money, number, t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';

const canManage = auth.can('warehouses.manage');

const warehouses = ref([]);
const loading = ref(true);
const loadError = ref('');
const search = ref('');
const status = ref('');

async function load() {
    loading.value = true;
    loadError.value = '';
    try {
        warehouses.value = (await api.get('/warehouses')).data;
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Not paginated by the API, so search and status filter run in the browser.
const filtered = computed(() => {
    const term = search.value.toLowerCase();
    return warehouses.value.filter(
        (w) =>
            (!term || [w.code, w.name, w.address].some((v) => v?.toLowerCase().includes(term))) &&
            (!status.value || (status.value === 'active') === (w.is_active !== false)),
    );
});

const totalValue = computed(() => warehouses.value.reduce((sum, warehouse) => sum + Number(warehouse.stock_value ?? 0), 0));
const share = (warehouse) => (totalValue.value ? (Number(warehouse.stock_value) / totalValue.value) * 100 : 0);

const form = useForm({ code: '', name: '', address: '', is_active: true });
const formOpen = ref(false);
const editing = ref(null);
const savedCode = ref(''); // the row that lands after saving

function openForm(warehouse = null) {
    editing.value = warehouse;
    form.reset(warehouse ? { code: warehouse.code, name: warehouse.name, address: warehouse.address ?? '', is_active: warehouse.is_active !== false } : {});
    formOpen.value = true;
}
useNewFromUrl(canManage, openForm);

async function save() {
    // Warehouses are addressed by code, so an edit goes to the code it had before the change.
    const saved = await form.submit((data) =>
        editing.value ? api.put(`/warehouses/${encodeURIComponent(editing.value.code)}`, data) : api.post('/warehouses', data),
    );
    if (!saved) return;
    savedCode.value = form.fields.code;
    toast.success(t(editing.value ? 'warehouses.updated' : 'warehouses.created', { code: form.fields.code }));
    formOpen.value = false;
    load();
}

const deleting = ref(null);

function deleted() {
    toast.success(t('warehouses.deleted', { code: deleting.value.code }));
    load();
}
</script>

<template>
    <PageHeader :title="t('nav.warehouses')" :subtitle="t('warehouses.subtitle')">
        <button v-if="canManage" class="btn" @click="openForm()">{{ t('warehouses.new') }}</button>
    </PageHeader>

    <div class="mb-3 flex flex-wrap gap-2">
        <SearchInput v-model="search" :placeholder="t('warehouses.search')" class="max-w-xs" />
        <select v-model="status" class="input w-auto!" :aria-label="t('field.status')">
            <option value="">{{ t('common.allStatuses') }}</option>
            <option value="active">{{ t('common.active') }}</option>
            <option value="inactive">{{ t('common.inactive') }}</option>
        </select>
    </div>

    <Card>
        <EmptyState v-if="loadError" error :title="t('warehouses.loadFailed')" :message="loadError">
            <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !filtered.length" :title="search || status ? t('warehouses.noMatch') : t('warehouses.empty')">
            <button v-if="canManage && !search && !status" class="btn" @click="openForm()">{{ t('warehouses.new') }}</button>
        </EmptyState>
        <table v-else class="data-table">
            <thead>
                <tr>
                    <th>{{ t('field.warehouse') }}</th>
                    <th>{{ t('field.address') }}</th>
                    <th class="w-1/4 min-w-36">{{ t('warehouses.share') }}</th>
                    <th class="num">{{ t('field.onHand') }}</th>
                    <th class="num">{{ t('field.stockValue') }}</th>
                    <th>{{ t('field.status') }}</th>
                    <th v-if="canManage"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && !warehouses.length"><td colspan="7" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="warehouse in filtered" :key="warehouse.code" :class="[warehouse.is_active ? '' : 'text-soft', warehouse.code === savedCode ? 'land' : '']">
                    <td>
                        <bdi class="font-semibold">{{ warehouse.name }}</bdi>
                        <span class="block text-sm text-soft"><bdi>{{ warehouse.code }}</bdi></span>
                    </td>
                    <td class="max-w-xs truncate text-soft" :title="warehouse.address"><bdi>{{ warehouse.address || '—' }}</bdi></td>
                    <td><PieceBar class="h-3!" :percent="share(warehouse)" :label="`${Math.round(share(warehouse))}%`" /></td>
                    <td class="num">{{ number(warehouse.quantity_on_hand ?? 0) }}</td>
                    <td class="num">{{ money(warehouse.stock_value ?? 0) }}</td>
                    <td><Badge :tone="warehouse.is_active ? 'good' : 'quiet'">{{ warehouse.is_active ? t('common.active') : t('common.inactive') }}</Badge></td>
                    <td v-if="canManage" class="text-end">
                        <button class="row-action" @click="openForm(warehouse)">{{ t('common.edit') }}</button>
                        <button class="row-action-danger" @click="deleting = warehouse">{{ t('common.delete') }}</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </Card>

    <Modal :open="formOpen" :title="editing ? t('warehouses.edit', { code: editing.code }) : t('warehouses.new')" @close="formOpen = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-[10rem_1fr]">
                <FormField :label="t('field.code')" name="code" :errors="form.errors" :hint="editing?.has_movements ? t('warehouses.codeLocked') : ''">
                    <input v-model="form.fields.code" class="input input-code" maxlength="20" :disabled="editing?.has_movements" />
                </FormField>
                <FormField :label="t('field.name')" name="name" :errors="form.errors">
                    <input v-model="form.fields.name" dir="auto" class="input" maxlength="255" />
                </FormField>
            </div>
            <FormField :label="t('field.address')" name="address" :errors="form.errors" optional>
                <textarea v-model="form.fields.address" dir="auto" rows="2" class="input"></textarea>
            </FormField>
            <label class="flex items-center gap-2">
                <input v-model="form.fields.is_active" type="checkbox" class="h-4 w-4 shrink-0 accent-act" />
                {{ t('warehouses.activeLabel') }}
            </label>
            <p v-if="form.errors.is_active" class="text-sm text-danger">{{ form.errors.is_active[0] }}</p>
            <FormActions :saving="form.saving" @cancel="formOpen = false" />
        </form>
    </Modal>

    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('warehouses.deleteTitle')"
        :message="t('warehouses.deleteText', { code: deleting?.code, name: deleting?.name })"
        :action="() => api.del(`/warehouses/${encodeURIComponent(deleting.code)}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
