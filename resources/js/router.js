import { createRouter, createWebHistory } from 'vue-router';
import { api } from './api';
import { auth } from './auth';
import LoginPage from './pages/LoginPage.vue';
import DashboardPage from './pages/DashboardPage.vue';
import ProductsPage from './pages/ProductsPage.vue';
import CategoriesPage from './pages/CategoriesPage.vue';
import WarehousesPage from './pages/WarehousesPage.vue';
import SuppliersPage from './pages/SuppliersPage.vue';
import AccountsPage from './pages/AccountsPage.vue';
import MovementsPage from './pages/MovementsPage.vue';
import StockCountPage from './pages/StockCountPage.vue';
import JournalPage from './pages/JournalPage.vue';
import PurchasesPage from './pages/PurchasesPage.vue';
import ReportsPage from './pages/ReportsPage.vue';
import UsersPage from './pages/UsersPage.vue';
import ForbiddenPage from './pages/ForbiddenPage.vue';

const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/login', name: 'login', component: LoginPage, meta: { guest: true } },
        { path: '/', name: 'dashboard', component: DashboardPage, meta: { permission: 'stock.view' } },
        { path: '/products/:sku?', name: 'products', component: ProductsPage, meta: { permission: 'products.view' } },
        { path: '/categories', name: 'categories', component: CategoriesPage, meta: { permission: 'products.view' } },
        { path: '/warehouses', name: 'warehouses', component: WarehousesPage, meta: { permission: 'warehouses.view' } },
        { path: '/suppliers', name: 'suppliers', component: SuppliersPage, meta: { permission: 'suppliers.view' } },
        { path: '/purchases', name: 'purchases', component: PurchasesPage, meta: { permission: 'purchases.view' } },
        { path: '/accounts', name: 'accounts', component: AccountsPage, meta: { permission: 'accounts.view' } },
        { path: '/movements', name: 'movements', component: MovementsPage, meta: { permission: 'stock.view' } },
        { path: '/count', name: 'count', component: StockCountPage, meta: { permission: 'stock.adjust' } },
        { path: '/journal', name: 'journal', component: JournalPage, meta: { permission: 'journal.view' } },
        { path: '/reports', name: 'reports', component: ReportsPage, meta: { permission: 'reports.view' } },
        { path: '/users', name: 'users', component: UsersPage, meta: { permission: 'users.manage' } },
        { path: '/forbidden', name: 'forbidden', component: ForbiddenPage },
        { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
});

// Every page except the login page needs a token; pages may also need a permission.
router.beforeEach(async (to) => {
    if (to.meta.guest) return auth.isLoggedIn ? { name: 'dashboard' } : true;
    if (!auth.isLoggedIn) return { name: 'login' };

    if (!auth.user) {
        try {
            auth.user = (await api.get('/me')).data;
        } catch {
            return { name: 'login' };
        }
    }

    if (to.meta.permission && !auth.can(to.meta.permission)) return { name: 'forbidden' };
});

export default router;
