<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api';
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
import SearchInput from '../components/SearchInput.vue';
import { number, t } from '../kit/i18n';

const canManage = auth.can('products.manage');

const categories = ref([]);
const loading = ref(true);
const loadError = ref('');
const search = ref('');

async function load() {
    loading.value = true;
    loadError.value = '';
    try {
        categories.value = (await api.get('/categories')).data;
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// The API returns every category (no pagination), so the search box filters in the browser.
const filtered = computed(() => {
    const term = search.value.toLowerCase();
    return categories.value.filter((c) => !term || c.name.toLowerCase().includes(term) || (c.description ?? '').toLowerCase().includes(term));
});

// Create / edit modal. `editing` is null for "New category", otherwise the row being edited.
const form = useForm({ name: '', description: '' });
const formOpen = ref(false);
const editing = ref(null);
const savedName = ref(''); // the row that lands after saving

function openForm(category = null) {
    editing.value = category;
    form.reset(category ? { name: category.name, description: category.description ?? '' } : {});
    formOpen.value = true;
}
useNewFromUrl(canManage, openForm);

async function save() {
    const saved = await form.submit((data) => (editing.value ? api.put(`/categories/${editing.value.id}`, data) : api.post('/categories', data)));
    if (!saved) return;
    savedName.value = form.fields.name;
    toast.success(t(editing.value ? 'categories.updated' : 'categories.created', { name: form.fields.name }));
    formOpen.value = false;
    load();
}

// Delete: the API answers 409 while products still use the category; ConfirmDialog shows that reason.
const deleting = ref(null);

function deleted() {
    toast.success(t('categories.deleted', { name: deleting.value.name }));
    load();
}
</script>

<template>
    <PageHeader :title="t('nav.categories')" :subtitle="t('categories.subtitle')">
        <button v-if="canManage" class="btn" @click="openForm()">{{ t('categories.new') }}</button>
    </PageHeader>

    <SearchInput v-model="search" :placeholder="t('categories.search')" class="mb-3 max-w-xs" />

    <Card>
        <EmptyState v-if="loadError" error :title="t('categories.loadFailed')" :message="loadError">
            <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !filtered.length" :title="search ? t('categories.noMatch') : t('categories.empty')">
            <button v-if="canManage && !search" class="btn" @click="openForm()">{{ t('categories.new') }}</button>
        </EmptyState>
        <table v-else class="data-table">
            <thead>
                <tr>
                    <th>{{ t('field.name') }}</th>
                    <th>{{ t('field.description') }}</th>
                    <th class="num">{{ t('categories.products') }}</th>
                    <th v-if="canManage"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && !categories.length"><td colspan="4" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="category in filtered" :key="category.id" :class="category.name === savedName ? 'land' : ''">
                    <td class="font-semibold"><bdi>{{ category.name }}</bdi></td>
                    <td class="max-w-md truncate text-soft" :title="category.description"><bdi>{{ category.description }}</bdi></td>
                    <td class="num">
                        <RouterLink :to="{ path: '/products', query: { category: category.id } }" class="link">{{ number(category.products_count) }}</RouterLink>
                    </td>
                    <td v-if="canManage" class="text-end">
                        <button class="row-action" @click="openForm(category)">{{ t('common.edit') }}</button>
                        <button class="row-action-danger" @click="deleting = category">{{ t('common.delete') }}</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </Card>

    <Modal :open="formOpen" :title="editing ? t('categories.edit', { name: editing.name }) : t('categories.new')" @close="formOpen = false">
        <form class="space-y-4" @submit.prevent="save">
            <FormField :label="t('field.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" dir="auto" class="input" maxlength="255" />
            </FormField>
            <FormField :label="t('field.description')" name="description" :errors="form.errors" optional>
                <textarea v-model="form.fields.description" dir="auto" rows="3" class="input"></textarea>
            </FormField>
            <FormActions :saving="form.saving" @cancel="formOpen = false" />
        </form>
    </Modal>

    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('categories.deleteTitle')"
        :message="t('categories.deleteText', { name: deleting?.name })"
        :action="() => api.del(`/categories/${deleting.id}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
