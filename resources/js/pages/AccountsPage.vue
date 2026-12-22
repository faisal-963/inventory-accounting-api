<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import AccountName from '../components/AccountName.vue';
import Badge from '../components/Badge.vue';
import Card from '../components/Card.vue';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import EmptyState from '../components/EmptyState.vue';
import FormActions from '../components/FormActions.vue';
import FormField from '../components/FormField.vue';
import Modal from '../components/Modal.vue';
import PageHeader from '../components/PageHeader.vue';
import { useForm } from '../composables/useForm';
import { useNewFromUrl } from '../composables/useNewFromUrl';
import { money, t } from '../kit/i18n';
import { accountName } from '../labels';
import { toast } from '../toast';

const canManage = auth.can('accounts.manage');
const types = ['asset', 'liability', 'equity', 'revenue', 'expense'];

const accounts = ref([]);
const loading = ref(true);
const loadError = ref('');
const savedCode = ref(''); // the row that lands after saving

async function load() {
    loading.value = true;
    loadError.value = '';
    try {
        accounts.value = (await api.get('/accounts')).data;
    } catch (e) {
        loadError.value = e.message;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

/** The API returns a flat list; this walks it from the top and records each account's depth. */
const tree = computed(() => {
    const childrenOf = {};
    for (const account of accounts.value) {
        (childrenOf[account.parent_code ?? ''] ??= []).push(account);
    }
    const walk = (parentCode, depth) =>
        (childrenOf[parentCode] ?? []).flatMap((account) => [{ ...account, depth }, ...walk(account.code, depth + 1)]);

    return walk('', 0);
});

const form = useForm({ code: '', name: '', type: 'asset', parent_code: '' });
const formOpen = ref(false);
const editing = ref(null);

// The form shows and saves the stored name, not the translated one.
function openForm(account = null, parent = null) {
    editing.value = account;
    if (account) form.reset({ code: account.code, name: account.name, type: account.type, parent_code: account.parent_code ?? '' });
    else form.reset(parent ? { type: parent.type, parent_code: parent.code } : {});
    formOpen.value = true;
}
useNewFromUrl(canManage, openForm);

/** Possible parents: same type, and not the edited account or anything below it (that would be a cycle). */
const parentOptions = computed(() => {
    const excluded = new Set();
    if (editing.value) {
        excluded.add(editing.value.code);
        // The tree lists parents before children, so one pass finds every descendant.
        for (const account of tree.value) {
            if (excluded.has(account.parent_code)) excluded.add(account.code);
        }
    }
    return tree.value.filter((account) => account.type === form.fields.type && !excluded.has(account.code));
});

// Changing the type can make the chosen parent invalid.
watch(
    () => form.fields.type,
    () => {
        if (!parentOptions.value.some((account) => account.code === form.fields.parent_code)) form.fields.parent_code = '';
    },
);

async function save() {
    const saved = await form.submit((data) => {
        const body = { ...data, parent_code: data.parent_code || null };
        return editing.value ? api.put(`/accounts/${encodeURIComponent(editing.value.code)}`, body) : api.post('/accounts', body);
    });
    if (!saved) return;
    savedCode.value = form.fields.code;
    toast.success(t(editing.value ? 'accounts.updated' : 'accounts.created', { code: form.fields.code }));
    formOpen.value = false;
    load();
}

const deleting = ref(null);
const canDelete = (account) => !account.is_system && !account.has_entries && !account.children_count;

function deleted() {
    toast.success(t('accounts.deleted', { code: deleting.value.code }));
    load();
}

const codeLocked = computed(() => Boolean(editing.value?.has_entries || editing.value?.is_system));
const typeLocked = computed(() => Boolean(editing.value?.has_entries || editing.value?.children_count));
</script>

<template>
    <PageHeader :title="t('nav.accounts')" :subtitle="t('accounts.subtitle')">
        <button v-if="canManage" class="btn" @click="openForm()">{{ t('accounts.new') }}</button>
    </PageHeader>

    <Card>
        <EmptyState v-if="loadError" error :title="t('accounts.loadFailed')" :message="loadError">
            <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
        </EmptyState>
        <EmptyState v-else-if="!loading && !tree.length" :title="t('accounts.empty')">
            <button v-if="canManage" class="btn" @click="openForm()">{{ t('accounts.new') }}</button>
        </EmptyState>
        <table v-else class="data-table">
            <thead>
                <tr>
                    <th>{{ t('field.account') }}</th>
                    <th>{{ t('field.type') }}</th>
                    <th class="num">{{ t('field.debit') }}</th>
                    <th class="num">{{ t('field.credit') }}</th>
                    <th class="num">{{ t('field.balance') }}</th>
                    <th v-if="canManage"><span class="sr-only">{{ t('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-if="loading && !tree.length"><td colspan="6" class="text-soft">{{ t('common.loading') }}</td></tr>
                <tr v-for="account in tree" :key="account.code" :class="account.code === savedCode ? 'land' : ''">
                    <td>
                        <!-- Depth is an indent from the inline start; a sub-account hangs from a short bar. -->
                        <span class="flex items-center gap-2.5" :class="account.depth ? '' : 'font-bold'" :style="{ paddingInlineStart: `${account.depth * 1.75}rem` }">
                            <span class="h-5 shrink-0" :class="account.depth ? 'w-1 bg-line' : 'w-1.5 bg-piece'"></span>
                            <AccountName :code="account.code" :name="account.name" />
                            <Badge v-if="account.is_system" :title="t('accounts.systemHint')">{{ t('accounts.system') }}</Badge>
                        </span>
                    </td>
                    <td class="text-soft">{{ t(`accounts.types.${account.type}`) }}</td>
                    <td class="num" :class="Number(account.debit) ? '' : 'text-soft'">{{ money(account.debit) }}</td>
                    <td class="num" :class="Number(account.credit) ? '' : 'text-soft'">{{ money(account.credit) }}</td>
                    <td class="num" :class="Number(account.balance) ? 'font-semibold' : 'text-soft'">{{ money(account.balance) }}</td>
                    <td v-if="canManage" class="text-end">
                        <button v-if="canDelete(account)" class="row-action-danger" @click="deleting = account">{{ t('common.delete') }}</button>
                        <button class="row-action" @click="openForm(null, account)">{{ t('accounts.addChild') }}</button>
                        <button class="row-action" @click="openForm(account)">{{ t('common.edit') }}</button>
                    </td>
                </tr>
            </tbody>
        </table>
    </Card>

    <Modal :open="formOpen" :title="editing ? t('accounts.edit', { code: editing.code }) : t('accounts.new')" @close="formOpen = false">
        <form class="space-y-4" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-[10rem_1fr]">
                <FormField :label="t('field.code')" name="code" :errors="form.errors" :hint="codeLocked ? t('accounts.codeLocked') : ''">
                    <input v-model="form.fields.code" class="input" maxlength="20" :disabled="codeLocked" />
                </FormField>
                <FormField :label="t('field.name')" name="name" :errors="form.errors">
                    <input v-model="form.fields.name" dir="auto" class="input" maxlength="255" />
                </FormField>
            </div>
            <FormField :label="t('field.type')" name="type" :errors="form.errors" :hint="typeLocked ? t('accounts.typeLocked') : ''">
                <select v-model="form.fields.type" class="input" :disabled="typeLocked">
                    <option v-for="type in types" :key="type" :value="type">{{ t(`accounts.types.${type}`) }}</option>
                </select>
            </FormField>
            <FormField :label="t('accounts.parent')" name="parent_code" :errors="form.errors" optional>
                <select v-model="form.fields.parent_code" class="input">
                    <option value="">{{ t('accounts.topLevel') }}</option>
                    <option v-for="account in parentOptions" :key="account.code" :value="account.code">{{ account.code }} · {{ accountName(account.code, account.name) }}</option>
                </select>
            </FormField>
            <FormActions :saving="form.saving" @cancel="formOpen = false" />
        </form>
    </Modal>

    <ConfirmDialog
        :open="Boolean(deleting)"
        :title="t('accounts.deleteTitle')"
        :message="t('accounts.deleteText', { code: deleting?.code, name: deleting && accountName(deleting.code, deleting.name) })"
        :action="() => api.del(`/accounts/${encodeURIComponent(deleting.code)}`)"
        @close="deleting = null"
        @done="deleted"
    />
</template>
