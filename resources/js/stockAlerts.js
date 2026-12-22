import { reactive } from 'vue';
import { api } from './api';
import { auth } from './auth';

/** Number of low-stock products: the badge in the navigation and the first line of the dashboard. */
export const stockAlerts = reactive({
    low: 0,

    /** Called after signing in and after anything that changes stock or reorder levels. */
    async refresh() {
        if (!auth.can('products.view')) return;
        const response = await api.get('/products?low_stock=1').catch(() => null);
        if (response) stockAlerts.low = response.meta.total;
    },
});
