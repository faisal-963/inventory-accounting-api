import { reactive, watch } from 'vue';
import { api } from '../api';

/**
 * Loads one report and loads it again when its address changes.
 *
 *   const report = useReport(() => `/reports/inventory-valuation${query({ warehouse: warehouse.value })}`);
 *   report.data   null until the first answer      report.error   the message, or ''      report.load()   try again
 */
export function useReport(url) {
    const report = reactive({ data: null, error: '', load });

    async function load() {
        const address = url();
        report.error = '';
        try {
            const data = await api.get(address);
            if (address === url()) report.data = data; // else a newer choice is already on its way
        } catch (e) {
            if (address === url()) report.error = e.message;
        }
    }

    watch(url, load, { immediate: true });

    return report;
}
