<script setup>
import { onMounted, ref } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import Badge from '../components/Badge.vue';
import Card from '../components/Card.vue';
import EmptyState from '../components/EmptyState.vue';
import FormActions from '../components/FormActions.vue';
import FormField from '../components/FormField.vue';
import Modal from '../components/Modal.vue';
import PageHeader from '../components/PageHeader.vue';
import { useForm } from '../composables/useForm';
import { useNewFromUrl } from '../composables/useNewFromUrl';
import { t } from '../kit/i18n';
import { grantLabel, roleLabel } from '../labels';
import { toast } from '../toast';

const users = ref([]);
const roles = ref([]);
const loadError = ref('');
const savedEmail = ref(''); // the row that lands after saving

async function load() {
    loadError.value = '';
    try {
        const [u, r] = await Promise.all([api.get('/users'), api.get('/roles')]);
        users.value = u.data;
        roles.value = r.data;
    } catch (e) {
        loadError.value = e.message;
    }
}

onMounted(load);

const form = useForm({ name: '', email: '', password: '', roles: ['viewer'] });
const formOpen = ref(false);

function openForm() {
    form.reset({ roles: ['viewer'] }); // a new array each time, because the checkboxes change it in place
    formOpen.value = true;
}
useNewFromUrl(true, openForm);

async function createUser() {
    if (!(await form.submit((data) => api.post('/users', data)))) return;
    savedEmail.value = form.fields.email;
    toast.success(t('users.created', { email: form.fields.email }));
    formOpen.value = false;
    load();
}

async function update(user, changes) {
    try {
        await api.patch(`/users/${user.id}`, changes);
        toast.success(t('users.updated', { name: user.name }));
    } catch (e) {
        toast.error(Object.values(e.errors ?? {}).flat()[0] ?? e.message);
    }
    load(); // also after a refusal, so the checkbox shows what is really stored
}

const hasRole = (user, role) => user.roles.some((r) => r.name === role.name);

function toggleRole(user, role, event) {
    const current = user.roles.map((r) => r.name);
    const next = current.includes(role.name) ? current.filter((name) => name !== role.name) : [...current, role.name];
    if (!next.length) {
        event.target.checked = true;
        toast.error(t('users.needsRole'));
        return;
    }
    update(user, { roles: next });
}
</script>

<template>
    <PageHeader :title="t('nav.users')" :subtitle="t('users.subtitle')">
        <button class="btn" @click="openForm">{{ t('users.new') }}</button>
    </PageHeader>

    <EmptyState v-if="loadError" error :title="t('users.loadFailed')" :message="loadError">
        <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
    </EmptyState>

    <template v-else>
        <Card>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('users.user') }}</th>
                        <th v-for="role in roles" :key="role.name" class="text-center!">{{ roleLabel(role) }}</th>
                        <th>{{ t('field.status') }}</th>
                        <th><span class="sr-only">{{ t('common.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="!users.length"><td :colspan="roles.length + 3" class="text-soft">{{ t('common.loading') }}</td></tr>
                    <tr v-for="user in users" :key="user.id" :class="user.email === savedEmail ? 'land' : ''">
                        <td :class="user.is_active ? '' : 'opacity-60'">
                            <bdi class="font-semibold">{{ user.name }}</bdi>
                            <span v-if="user.id === auth.user?.id" class="ms-1 text-soft">({{ t('users.you') }})</span>
                            <span class="block text-sm text-soft"><bdi>{{ user.email }}</bdi></span>
                        </td>
                        <td v-for="role in roles" :key="role.name" class="text-center">
                            <input
                                type="checkbox"
                                class="h-5 w-5 cursor-pointer align-middle accent-act"
                                :checked="hasRole(user, role)"
                                :aria-label="t('users.roleFor', { role: roleLabel(role), name: user.name })"
                                @change="toggleRole(user, role, $event)"
                            />
                        </td>
                        <td><Badge :tone="user.is_active ? 'good' : 'quiet'">{{ user.is_active ? t('common.active') : t('common.inactive') }}</Badge></td>
                        <td class="text-end">
                            <button :class="user.is_active ? 'row-action-danger' : 'row-action'" @click="update(user, { is_active: !user.is_active })">
                                {{ user.is_active ? t('users.deactivate') : t('users.activate') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </Card>

        <h2 class="mt-8 mb-3 text-lg font-semibold">{{ t('users.grantsTitle') }}</h2>
        <div class="pieces flex-wrap">
            <section v-for="role in roles" :key="role.name" class="flex-1 basis-44 border-t-4 border-piece bg-panel p-4">
                <h3 class="font-bold">{{ roleLabel(role) }}</h3>
                <ul class="mt-1 text-soft">
                    <li v-for="grant in role.grants" :key="grant" :title="grant">{{ grantLabel(grant) }}</li>
                </ul>
            </section>
        </div>
    </template>

    <Modal :open="formOpen" :title="t('users.new')" @close="formOpen = false">
        <form class="space-y-4" @submit.prevent="createUser">
            <FormField :label="t('field.name')" name="name" :errors="form.errors">
                <input v-model="form.fields.name" dir="auto" class="input" maxlength="255" autocomplete="off" />
            </FormField>
            <FormField :label="t('field.email')" name="email" :errors="form.errors">
                <input v-model="form.fields.email" type="email" class="input input-code" autocomplete="off" />
            </FormField>
            <FormField :label="t('field.password')" name="password" :errors="form.errors" :hint="t('users.passwordHint')">
                <input v-model="form.fields.password" type="password" class="input input-code" autocomplete="new-password" />
            </FormField>
            <fieldset>
                <legend class="mb-1 font-semibold">{{ t('users.roles') }}</legend>
                <label v-for="role in roles" :key="role.name" class="flex items-center gap-2 py-1">
                    <input v-model="form.fields.roles" type="checkbox" :value="role.name" class="h-4 w-4 accent-act" /> {{ roleLabel(role) }}
                </label>
                <p v-if="form.errors.roles" class="text-sm text-danger" role="alert">{{ form.errors.roles[0] }}</p>
            </fieldset>
            <FormActions :saving="form.saving" @cancel="formOpen = false" />
        </form>
    </Modal>
</template>
