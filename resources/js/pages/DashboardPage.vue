<script setup>
import { computed, onMounted, ref } from 'vue';
import { api } from '../api';
import { auth } from '../auth';
import Card from '../components/Card.vue';
import CutBar, { tint } from '../components/CutBar.vue';
import EmptyState from '../components/EmptyState.vue';
import Hint from '../components/Hint.vue';
import MovementType from '../components/MovementType.vue';
import PageHeader from '../components/PageHeader.vue';
import { money, number, t } from '../kit/i18n';
import PieceBar from '../kit/PieceBar.vue';
import PieceStats from '../kit/PieceStats.vue';
import { day } from '../labels';
import { stockAlerts } from '../stockAlerts';

const canReports = auth.can('reports.view'); // the ledger figures; other roles still see stock and movements
const canReceive = auth.can('stock.receive');
const canRecord = ['stock.receive', 'stock.issue', 'stock.transfer', 'stock.adjust'].some((permission) => auth.can(permission));

const valuation = ref(null);
const trialBalance = ref(null);
const products = ref([]);
const lowStock = ref([]);
const movements = ref([]);
const productCount = ref(null);
const movementCount = ref(null);
const loaded = ref(false); // until then the figures show "…" rather than zeros that look real
const loadError = ref('');

async function load() {
    loadError.value = '';
    try {
        const [v, tb, low, m, p] = await Promise.all([
            canReports ? api.get('/reports/inventory-valuation') : null,
            canReports ? api.get('/reports/trial-balance') : null,
            api.get('/products?low_stock=1'),
            api.get('/stock/movements'),
            api.get('/products'),
        ]);
        valuation.value = v;
        trialBalance.value = tb;
        lowStock.value = low.data;
        stockAlerts.low = low.meta.total;
        products.value = p.data;
        productCount.value = p.meta.total;
        movements.value = m.data.slice(0, 7);
        movementCount.value = m.meta.total;
        loaded.value = true;
    } catch (e) {
        loadError.value = e.message;
    }
}

onMounted(load);

const greeting = computed(() => {
    const hour = new Date().getHours();
    const key = hour < 12 ? 'morning' : hour < 18 ? 'afternoon' : 'evening';
    return t(`dashboard.${key}`, { name: auth.user.name });
});

const status = computed(() => {
    if (!loaded.value) return t('common.loading');
    return stockAlerts.low ? t('dashboard.lowCount', { n: stockAlerts.low }) : t('dashboard.allGood');
});

// The key invariant of the system: the Inventory account in the ledger
// must equal the value of the open FIFO batches.
const ledgerValue = computed(() => trialBalance.value?.rows.find((row) => row.account === '1300')?.balance ?? '0.00');
const reconciled = computed(() => valuation.value && ledgerValue.value === valuation.value.total_value);

const stats = computed(() => {
    const ready = loaded.value;
    const movementStat = { label: t('dashboard.movements'), value: ready ? number(movementCount.value) : null, note: ready ? t('dashboard.movementsNote', { n: productCount.value }) : '', to: '/movements' };

    if (!canReports) {
        return [
            { label: t('dashboard.products'), value: ready ? number(productCount.value) : null, to: '/products' },
            { label: t('dashboard.lowStock'), value: ready ? number(stockAlerts.low) : null, to: '/products?low_stock=1' },
            movementStat,
        ];
    }

    return [
        { label: t('dashboard.value'), value: ready ? money(valuation.value.total_value) : null, note: t('dashboard.valueNote'), to: '/reports' },
        { label: t('dashboard.account'), value: ready ? money(ledgerValue.value) : null, note: t('dashboard.accountNote'), to: auth.can('journal.view') ? '/journal' : '/reports' },
        {
            label: t('dashboard.reconciled'),
            value: ready ? t(reconciled.value ? 'dashboard.yes' : 'dashboard.no') : null,
            note: !ready ? '' : reconciled.value ? t(trialBalance.value.balanced ? 'dashboard.balanced' : 'dashboard.unbalanced') : t('dashboard.difference', { amount: money(valuation.value.total_value - ledgerValue.value) }),
            danger: ready && !reconciled.value,
            to: '/reports',
        },
        movementStat,
    ];
});

/** Low products first, emptiest on top; then others with a reorder level, so the list always has something to compare. */
const levels = computed(() => {
    const ratio = (product) => product.quantity_on_hand / product.reorder_level;
    const byRatio = (list) => list.filter((product) => product.reorder_level > 0).sort((a, b) => ratio(a) - ratio(b));
    const others = products.value.filter((product) => product.is_active && !product.is_low_stock);
    return [...byRatio(lowStock.value), ...byRatio(others)].slice(0, 6).map((product) => ({ ...product, percent: Math.min(ratio(product) * 100, 100) }));
});

/** The whole stock value as one bar cut by product. After the fifth piece the rest is one piece. */
const shares = computed(() => {
    const byProduct = {};
    for (const row of valuation.value?.rows ?? []) {
        const product = (byProduct[row.sku] ??= { sku: row.sku, name: row.name, value: 0, stock: [] });
        product.value += Number(row.value);
        product.stock.push(row);
    }
    const sorted = Object.values(byProduct).sort((a, b) => b.value - a.value);
    const rest = sorted.slice(5);
    if (rest.length > 1) sorted.splice(5, rest.length, { name: t('dashboard.others'), value: rest.reduce((sum, product) => sum + product.value, 0), stock: [] });
    return sorted;
});
const percentOfValue = (product) => `${Math.round((product.value / Number(valuation.value.total_value)) * 100)}%`;
const sharePieces = computed(() => shares.value.map((product) => ({ key: product.name, size: product.value, text: percentOfValue(product), note: product.sku ?? product.name, title: `${product.name}: ${money(product.value)}` })));
</script>

<template>
    <PageHeader :title="greeting" :subtitle="status">
        <RouterLink v-if="canRecord" to="/movements" class="btn">{{ t('dashboard.newMovement') }}</RouterLink>
    </PageHeader>

    <Hint id="finder">{{ t('dashboard.tip') }}</Hint>

    <EmptyState v-if="loadError" error :title="loadError">
        <button class="btn-secondary" @click="load">{{ t('common.retry') }}</button>
    </EmptyState>

    <template v-else>
        <PieceStats :stats="stats" />

        <div class="mt-4 grid gap-4 xl:grid-cols-2">
            <Card :title="t('dashboard.levels')" :class="canReports ? '' : 'xl:col-span-2'">
                <template #action>
                    <RouterLink v-if="stockAlerts.low" :to="{ name: 'products', query: { low_stock: 1 } }" class="link">{{ t('dashboard.seeLow') }}</RouterLink>
                </template>
                <ul>
                    <li v-for="product in levels" :key="product.sku" class="py-2.5">
                        <div class="mb-1 flex items-baseline gap-x-3">
                            <RouterLink :to="`/products/${product.sku}`" class="link" :title="product.sku"><bdi>{{ product.name }}</bdi></RouterLink>
                            <bdi dir="ltr" class="ms-auto shrink-0 tabular-nums"><strong>{{ number(product.quantity_on_hand) }}</strong> / {{ number(product.reorder_level) }}</bdi>
                        </div>
                        <PieceBar
                            :percent="product.percent"
                            :color="product.is_low_stock ? 'var(--warn)' : undefined"
                            :label="t('dashboard.levelLabel', { name: product.name, quantity: product.quantity_on_hand, level: product.reorder_level })"
                        />
                        <p v-if="product.is_low_stock" class="mt-1 flex justify-between text-sm">
                            <span class="font-semibold" :class="product.quantity_on_hand ? 'text-warn' : 'text-danger'">{{ product.quantity_on_hand ? t('dashboard.lowStock') : t('dashboard.outOfStock') }}</span>
                            <RouterLink v-if="canReceive" :to="{ name: 'movements', query: { record: 'receipts', sku: product.sku } }" class="link">{{ t('movements.kinds.receipts.record') }}</RouterLink>
                        </p>
                    </li>
                </ul>
                <EmptyState v-if="loaded && !levels.length" :title="t('dashboard.noProducts')" />
            </Card>

            <Card v-if="canReports" :title="t('dashboard.byProduct')">
                <template v-if="shares.length">
                    <CutBar :pieces="sharePieces" :label="sharePieces.map((piece) => piece.title).join(t('common.comma'))" />
                    <table class="data-table mt-3">
                        <tbody>
                            <tr v-for="(product, i) in shares" :key="product.name">
                                <td class="whitespace-normal!">
                                    <span class="flex items-baseline gap-2">
                                        <span class="h-3.5 w-3.5 shrink-0 translate-y-0.5" :style="{ background: tint(i) }"></span>
                                        <RouterLink v-if="product.sku" :to="`/products/${product.sku}`" class="link"><bdi>{{ product.name }}</bdi></RouterLink>
                                        <template v-else>{{ product.name }}</template>
                                    </span>
                                </td>
                                <td class="whitespace-normal! text-soft">
                                    <span class="flex flex-wrap gap-x-4"><bdi v-for="row in product.stock" :key="row.warehouse">{{ row.warehouse }} {{ number(row.quantity) }}</bdi></span>
                                </td>
                                <td class="num">{{ money(product.value) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </template>
                <EmptyState v-else-if="loaded" :title="t('dashboard.noStock')" />
            </Card>

            <Card :title="t('dashboard.latest')" class="xl:col-span-2">
                <template #action><RouterLink to="/movements" class="link">{{ t('dashboard.seeAll') }}</RouterLink></template>
                <table v-if="movements.length" class="data-table">
                    <thead>
                        <tr>
                            <th>{{ t('field.type') }}</th>
                            <th>{{ t('field.product') }}</th>
                            <th>{{ t('field.warehouse') }}</th>
                            <th>{{ t('field.date') }}</th>
                            <th class="num">{{ t('field.quantity') }}</th>
                            <th class="num">{{ t('field.cost') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="movement in movements" :key="movement.id">
                            <td><MovementType :type="movement.type" /></td>
                            <td><RouterLink :to="`/products/${movement.sku}`" class="link"><bdi>{{ movement.sku }}</bdi></RouterLink></td>
                            <td><bdi>{{ movement.warehouse }}</bdi><template v-if="movement.to_warehouse"> <span class="inline-block rtl:-scale-x-100">→</span> <bdi>{{ movement.to_warehouse }}</bdi></template></td>
                            <td>{{ day(movement.occurred_at) }}</td>
                            <td class="num">{{ number(movement.quantity) }}</td>
                            <td class="num">{{ money(movement.total_cost) }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-else-if="loaded" :title="t('dashboard.noMovements')">
                    <RouterLink v-if="canRecord" to="/movements" class="btn">{{ t('dashboard.newMovement') }}</RouterLink>
                </EmptyState>
            </Card>
        </div>
    </template>
</template>
