<script setup>
import { computed, ref, watch, watchEffect } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from './api';
import { auth } from './auth';
import ToastHost from './components/ToastHost.vue';
import { finderCommands, findRecords } from './finder';
import AppShell from './kit/AppShell.vue';
import { t } from './kit/i18n';
import QuickFinder from './kit/QuickFinder.vue';
import { roleList } from './labels';
import { stockAlerts } from './stockAlerts';

const route = useRoute();
const router = useRouter();
const finder = ref(null);

// Navigation grouped by business area. Each link keeps the permission its page needs.
const areas = [
    {
        key: 'inventory',
        links: [
            { to: '/', name: 'dashboard', permission: 'stock.view' },
            { to: '/products', name: 'products', permission: 'products.view' },
            { to: '/movements', name: 'movements', permission: 'stock.view' },
            { to: '/count', name: 'count', permission: 'stock.adjust' },
            { to: '/warehouses', name: 'warehouses', permission: 'warehouses.view' },
            { to: '/categories', name: 'categories', permission: 'products.view' },
        ],
    },
    {
        key: 'purchasing',
        links: [
            { to: '/purchases', name: 'purchases', permission: 'purchases.view' },
            { to: '/suppliers', name: 'suppliers', permission: 'suppliers.view' },
        ],
    },
    {
        key: 'accounting',
        links: [
            { to: '/journal', name: 'journal', permission: 'journal.view' },
            { to: '/accounts', name: 'accounts', permission: 'accounts.view' },
            { to: '/reports', name: 'reports', permission: 'reports.view' },
        ],
    },
    { key: 'admin', links: [{ to: '/users', name: 'users', permission: 'users.manage' }] },
];

// Only what the user's roles allow; an area whose links are all hidden goes too.
// Computed, so the labels follow the language and the badge follows the stock.
const sections = computed(() =>
    areas
        .map((area) => ({
            heading: t(`sections.${area.key}`),
            links: area.links
                .filter((link) => auth.can(link.permission))
                .map((link) => ({ to: link.to, label: t(`nav.${link.name}`), badge: link.name === 'products' ? stockAlerts.low : 0 })),
        }))
        .filter((section) => section.links.length),
);

const commands = computed(() => finderCommands(sections.value));

// The browser tab says which page it is, in the current language.
watchEffect(() => {
    document.title = route.name ? `${t(`nav.${route.name}`)} · ${t('app.name')}` : t('app.name');
});

watch(() => auth.user?.id, () => stockAlerts.refresh());

async function logout() {
    await api.post('/logout').catch(() => {});
    auth.setToken(null);
    router.push({ name: 'login' });
}
</script>

<template>
    <template v-if="auth.isLoggedIn && auth.user">
        <AppShell id="shell" :name="t('app.name')" :sections="sections" @find="finder.open()">
            <template #account>
                <div class="px-2.5">
                    <p class="font-semibold"><bdi>{{ auth.user.name }}</bdi></p>
                    <p class="text-sm text-soft">{{ roleList(auth.user) }}</p>
                    <button type="button" class="link mt-1 text-sm" @click="logout">{{ t('common.signOut') }}</button>
                </div>
            </template>
            <RouterView />
        </AppShell>
        <QuickFinder ref="finder" :commands="commands" :search="findRecords" />
    </template>
    <!-- Only the login page: right after signing out the route is still the old page, which needs a user. -->
    <RouterView v-else-if="route.meta.guest" />
    <ToastHost />
</template>
