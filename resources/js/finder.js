import { api, query } from './api';
import { auth } from './auth';
import { t } from './kit/i18n';
import router from './router';

/** What the quick finder (Ctrl+K) offers. Everything here is limited to what the user's roles allow. */

const actions = [
    { key: 'movements.kinds.receipts.record', permission: 'stock.receive', to: { name: 'movements', query: { record: 'receipts' } } },
    { key: 'movements.kinds.issues.record', permission: 'stock.issue', to: { name: 'movements', query: { record: 'issues' } } },
    { key: 'movements.kinds.transfers.record', permission: 'stock.transfer', to: { name: 'movements', query: { record: 'transfers' } } },
    { key: 'movements.kinds.adjustments.record', permission: 'stock.adjust', to: { name: 'movements', query: { record: 'adjustments' } } },
    { key: 'dashboard.seeLow', permission: 'products.view', to: { name: 'products', query: { low_stock: 1 } } },
    { key: 'products.new', permission: 'products.manage', to: { name: 'products', query: { new: 1 } } },
    { key: 'purchases.new', permission: 'purchases.manage', to: { name: 'purchases', query: { new: 1 } } },
    { key: 'suppliers.new', permission: 'suppliers.manage', to: { name: 'suppliers', query: { new: 1 } } },
    { key: 'warehouses.new', permission: 'warehouses.manage', to: { name: 'warehouses', query: { new: 1 } } },
    { key: 'categories.new', permission: 'products.manage', to: { name: 'categories', query: { new: 1 } } },
    { key: 'accounts.new', permission: 'accounts.manage', to: { name: 'accounts', query: { new: 1 } } },
    { key: 'users.new', permission: 'users.manage', to: { name: 'users', query: { new: 1 } } },
];

/** `sections` is the navigation, already filtered by permission. */
export const finderCommands = (sections) => [
    ...sections.flatMap((section) => section.links.map((link) => ({ label: link.label, hint: t('finder.page'), run: () => router.push(link.to) }))),
    ...actions.filter((action) => auth.can(action.permission)).map((action) => ({ label: t(action.key), hint: t('finder.action'), run: () => router.push(action.to) })),
];

/** Products and suppliers, through the same list endpoints their pages use. */
export async function findRecords(term) {
    const search = async (path, permission) => (auth.can(permission) ? (await api.get(`${path}${query({ search: term })}`)).data.slice(0, 5) : []);
    const [products, suppliers] = await Promise.all([search('/products', 'products.view'), search('/suppliers', 'suppliers.view')]);

    return [
        ...products.map((product) => ({
            label: `${product.sku} · ${product.name}`,
            hint: t('finder.product'),
            run: () => router.push({ name: 'products', params: { sku: product.sku } }),
        })),
        ...suppliers.map((supplier) => ({
            label: `${supplier.code} · ${supplier.name}`,
            hint: t('finder.supplier'),
            run: () => router.push({ name: 'suppliers', query: { search: supplier.code } }),
        })),
    ];
}
