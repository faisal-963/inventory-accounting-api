<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { api, query } from '../api';
import { auth } from '../auth';
import Badge from '../components/Badge.vue';
import Card from '../components/Card.vue';
import EmptyState from '../components/EmptyState.vue';
import Modal from '../components/Modal.vue';
import PageHeader from '../components/PageHeader.vue';
import Pagination from '../components/Pagination.vue';
import PurchaseOrderForm from '../components/PurchaseOrderForm.vue';
import Tabs from '../components/Tabs.vue';
import { useNewFromUrl } from '../composables/useNewFromUrl';
import { useReport } from '../composables/useReport';
import { money, number, t } from '../kit/i18n';
import { day } from '../labels';
import { stockAlerts } from '../stockAlerts';
import { toast } from '../toast';

const canManage = auth.can('purchases.manage');
const route = useRoute();

const statuses = ['open', 'received', 'cancelled'];
const tones = { open: 'warn', received: 'good', cancelled: 'quiet' };
const status = computed(() => (statuses.includes(route.query.status) ? route.query.status : ''));
const tabs = computed(() => ['', ...statuses].map((key) => ({ key, label: t(`purchases.${key || 'all'}`), to: `/purchases${query({ status: key })}` })));

const page = ref(1);
watch(status, () => (page.value = 1));
const list = useReport(() => `/purchase-orders${query({ status: status.value, page: page.value })}`);
const orders = computed(() => list.data?.data ?? []);

const creating = ref(false);
const forSupplier = ref('');
function openForm(supplier = '') {
    forSupplier.value = supplier;
    creating.value = true;
}
useNewFromUrl(canManage, () => openForm(route.query.supplier)); // the buying report links here

function created() {
    creating.value = false;
    list.load();
}

const order = ref(null); // the one shown in the drawer
const busy = ref(false);

/** `action` is "receive" or "cancel". */
async function finish(action) {
    busy.value = true;
    try {
        const { data } = await api.post(`/purchase-orders/${order.value.id}/${action}`);
        toast.success(t(`purchases.${action}Done`, { number: data.number }));
        order.value = null;
        list.load();
        stockAlerts.refresh();
    } catch (e) {
        toast.error(e.message);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PageHeader :title="t('nav.purchases')" :subtitle="t('purchases.subtitle')">
        <button v-if="canManage" class="btn" @click="openForm()">{{ t('purchases.new') }}</button>
    </PageHeader>
    <Tabs :tabs="tabs" :current="status" />

    <Card>
        <EmptyState v-if="list.error" error :title="t('purchases.loadFailed')" :message="list.error">
            <button class="btn-secondary" @click="list.load">{{ t('common.retry') }}</button>
        </EmptyState>
        <p v-else-if="!list.data" class="text-soft">{{ t('common.loading') }}</p>
        <EmptyState v-else-if="!orders.length" :title="t('purchases.empty')">
            <button v-if="canManage" class="btn" @click="openForm()">{{ t('purchases.new') }}</button>
        </EmptyState>
        <template v-else>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ t('purchases.order') }}</th>
                        <th>{{ t('field.supplier') }}</th>
                        <th>{{ t('field.warehouse') }}</th>
                        <th class="num">{{ t('nav.products') }}</th>
                        <th class="num">{{ t('common.total') }}</th>
                        <th>{{ t('field.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in orders" :key="row.id">
                        <td>
                            <button type="button" class="link" @click="order = row"><bdi>{{ row.number }}</bdi></button>
                            <span class="block text-sm text-soft">{{ day(row.ordered_on) }}</span>
                        </td>
                        <td><bdi>{{ row.supplier.name }}</bdi></td>
                        <td><bdi>{{ row.warehouse }}</bdi></td>
                        <td class="num">{{ number(row.lines.length) }}</td>
                        <td class="num">{{ money(row.total) }}</td>
                        <td><Badge :tone="tones[row.status]">{{ t(`purchases.${row.status}`) }}</Badge></td>
                    </tr>
                </tbody>
            </table>
            <Pagination :meta="list.data.meta" @change="page = $event" />
        </template>
    </Card>

    <Modal :open="creating" :title="t('purchases.new')" wide @close="creating = false">
        <PurchaseOrderForm :supplier="forSupplier" @saved="created" @cancel="creating = false" />
    </Modal>

    <Modal :open="Boolean(order)" :title="order?.number" drawer @close="order = null">
        <template v-if="order">
            <p class="mb-1 flex flex-wrap items-center gap-3">
                <strong><bdi>{{ order.supplier.name }}</bdi></strong>
                <Badge :tone="tones[order.status]">{{ t(`purchases.${order.status}`) }}</Badge>
            </p>
            <p class="mb-4 text-soft">
                {{ t('purchases.orderedOn', { date: day(order.ordered_on), warehouse: order.warehouse }) }}
                <template v-if="order.received_at">{{ t('purchases.receivedOn', { date: day(order.received_at) }) }}</template>
            </p>
            <p v-if="order.notes" class="mb-4 border-s-4 border-line ps-3"><bdi>{{ order.notes }}</bdi></p>

            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>{{ t('field.product') }}</th>
                            <th class="num">{{ t('field.quantity') }}</th>
                            <th class="num">{{ t('field.unitCost') }}</th>
                            <th class="num">{{ t('common.total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="line in order.lines" :key="line.sku">
                            <td>
                                <bdi>{{ line.name }}</bdi>
                                <span class="block text-sm text-soft"><bdi>{{ line.sku }}</bdi></span>
                            </td>
                            <td class="num">{{ number(line.quantity) }} <bdi class="text-soft">{{ line.unit }}</bdi></td>
                            <td class="num">{{ money(line.unit_cost) }}</td>
                            <td class="num">{{ money(line.total) }}</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="font-bold"><td colspan="3">{{ t('common.total') }}</td><td class="num">{{ money(order.total) }}</td></tr>
                    </tfoot>
                </table>
            </div>

            <template v-if="order.status === 'open'">
                <p class="mt-6 mb-3 text-soft">{{ t('purchases.receiveHint', { warehouse: order.warehouse }) }}</p>
                <div class="flex flex-wrap gap-2">
                    <button v-if="auth.can('stock.receive')" type="button" class="btn" :disabled="busy" @click="finish('receive')">{{ t('purchases.receive') }}</button>
                    <button v-if="canManage" type="button" class="row-action-danger" :disabled="busy" @click="finish('cancel')">{{ t('purchases.cancel') }}</button>
                </div>
            </template>
        </template>
    </Modal>
</template>
