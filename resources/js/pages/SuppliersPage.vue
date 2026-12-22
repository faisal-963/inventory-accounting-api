<script setup>
import { onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, query } from '../api';
import { auth } from '../auth';
import { toast } from '../toast';
import { useForm } from '../composables/useForm';
import { useNewFromUrl } from '../composables/useNewFromUrl';
import Card from '../components/Card.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import EmptyState from '../components/EmptyState.vue';
import FormActions from '../components/FormActions.vue';
import FormField from '../components/FormField.vue';
import Modal from '../components/Modal.vue';
import PageHeader from '../components/PageHeader.vue';
import Pagination from '../components/Pagination.vue';
import SearchInput from '../components/SearchInput.vue';
import { money, number, t } from '../kit/i18n';

const canManage = auth.can('suppliers.manage');

const suppliers = ref([]);
const meta = ref(null);
const loading = ref(true);
const loadError = ref('');
// The quick finder opens a supplier as ?search=SUP-001.
const route = useRoute();
const search = ref(route.query.search ?? '');
watch(
    () => route.query.search,
    (value) => value && (search.value = value),
);
const page = ref(1);
let latestRequest = 0;

// The API paginates (25 per page) and searches code, name, email and phone on the server.
async function load() {
    const requestId = ++latestRequest;
    loading.value = true;
    loadError.value = '';
    try {
        const response = await api.get(`/suppliers${query({ search: search.value, page: page.value })}`);
        if (requestId !== latestRequest) return; // a newer search already started; ignore this answer
        suppliers.value = response.data;
        meta.value = response.meta;
    } catch (e) {
        if (requestId !== latestRequest) return;
        loadError.value = e.message;
    } finally {
        if (requestId === latestRequest) loading.value = false;
    }
}

onMounted(load);

watch(search, () => {
    page.value = 1;
    load();
});

function goTo(next) {
    page.value = next;
    load();
}

const form = useForm({ code: '', name: '', phone: '', email: '', address: '' });
const formOpen = ref(false);
const editing = ref(null);
const savedCode = ref(''); // the row that lands after saving

function openForm(supplier = null) {
    editing.value = supplier;
    form.reset(
        supplier
            ? { code: supplier.code, name: supplier.name, phone: supplier.phone ?? '', email: supplier.email ?? '', address: supplier.address ?? '' }
            : {},
    );
    formOpen.value = true;
}
useNewFromUrl(canManage, openForm);

async function save() {
    const saved = await form.submit((data) => (editing.value ? api.put(`/suppliers/${editing.value.id}`, data) : api.post('/suppliers', data)));
    if (!saved) return;
    savedCode.value = form.fields.code;
    toast.success(t(editing.value ? 'suppliers.updated' : 'suppliers.created', { code: form.fields.code }));
    formOpen.value = false;
    load();
}

const deleting = ref(null);

function deleted() {
    toast.success(t('suppliers.deleted', { code: deleting.value.code }));
    // Deleting the last row of a page would leave it empty; step back one page.
    if (suppliers.value.length === 1 && page.value > 1) page.value--;
    load();
}
</script>

<template>
    <PageHeader :title="t('nav.suppliers')" :subtitle="t('suppliers.subtitle')">
        <button v-if="canManage" class="btn" @click="openForm()">{{ t('suppliers.new') }}</button>
    </PageHeader>

    <SearchInput v-model="search" :placeholder="t('suppliers.search')" class="mb-3 max-w-sm" />

    <Card>
        <EmptyState v-if="loadError" error :title="t('suppliers.loadFailed')" :message="loadError">
            <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !suppliers.length" :title="search ? t('suppliers.noMatch') : t('suppliers.empty')">
            <button v-if="canManage && !search" class="btn" @click="openForm()">{{ t('suppliers.new') }}</button>
        </EmptyState>
        <table v-else class="data-table" :class="loading ? 'opacity-60' : ''">
            <thead>
                <tr>
                    <th>{{ t('field.supplier') }}</th>
                    <th>{{ t('field.phone') }}</th>
                    <th>{{ t('field.email') }}</th>
                    <th class="num">{{ t('suppliers.receipts') }}</th>
                    <th class="num">{{ t('suppliers.totalReceived') }}</th>
                    <th v-if="canManage"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && !suppliers.length"><td colspan="6" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="supplier in suppliers" :key="supplier.id" :class="supplier.code === savedCode ? 'land' : ''">
                    <td>
                        <bdi class="font-semibold">{{ supplier.name }}</bdi>
                        <span class="block text-sm text-soft"><bdi>{{ supplier.code }}</bdi></span>
                    </td>
                    <td><a v-if="supplier.phone" :href="`tel:${supplier.phone}`" class="hover:text-act"><bdi dir="ltr">{{ supplier.phone }}</bdi></a></td>
                    <td><a v-if="supplier.email" :href="`mailto:${supplier.email}`" class="hover:text-act"><bdi dir="ltr">{{ supplier.email }}</bdi></a></td>
                    <td class="num">
                        <RouterLink v-if="supplier.receipts_count" :to="{ path: '/movements', query: { supplier: supplier.code } }" class="link">{{ number(supplier.receipts_count) }}</RouterLink>
                        <span v-else class="text-soft">0</span>
                    </td>
                    <td class="num" :class="supplier.receipts_count ? '' : 'text-soft'">{{ money(supplier.total_received) }}</td>
                    <td v-if="canManage" class="text-end">
                        <button class="row-action" @click="openForm(supplier)">{{ t('common.edit') }}</button>
                        <button class="row-action-danger" @click="deleting = supplier">{{ t('common.delete') }}</button>
                    </td>
                </tr>
            </tbody>
        </table>
        <Pagination v-if="!loadError" :meta="meta" @change="goTo" />
    </Card>

    <Modal :open="formOpen" :title="editing ? t('suppliers.edit', { code: editing.code }) : t('suppliers.new')" wide @close="formOpen = false">
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField :label="t('field.code')" name="code" :errors="form.errors">
                <input v-model="form.fields.code" class="input input-code" maxlength="20" placeholder="SUP-003" />
            </FormField>
            <FormField :label="t('field.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" dir="auto" class="input" maxlength="255" />
            </FormField>
            <FormField :label="t('field.phone')" name="phone" :errors="form.errors" optional>
                <input v-model="form.fields.phone" type="tel" class="input input-code" />
            </FormField>
            <FormField :label="t('field.email')" name="email" :errors="form.errors" optional>
                <input v-model="form.fields.email" type="email" class="input input-code" />
            </FormField>
            <FormField :label="t('field.address')" name="address" :errors="form.errors" optional class="sm:col-span-2">
                <textarea v-model="form.fields.address" dir="auto" rows="2" class="input"></textarea>
            </FormField>
            <FormActions class="sm:col-span-2" :saving="form.saving" @cancel="formOpen = false" />
        </form>
    </Modal>

    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('suppliers.deleteTitle')"
        :message="t('suppliers.deleteText', { code: deleting?.code, name: deleting?.name })"
        :action="() => api.del(`/suppliers/${deleting.id}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
