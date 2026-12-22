import { reactive } from 'vue';

/**
 * A tiny global notification store. Any page can call toast.success('Saved.') or toast.error(e.message);
 * ToastHost.vue (mounted once in App.vue) renders the list. Each toast removes itself after a few seconds.
 */
export const toasts = reactive([]);

let nextId = 1;

function push(type, message, timeout) {
    const id = nextId++;
    // One confirmation at a time: a stack of them would cover the page. Errors stay until they are read.
    if (type === 'success') toasts.splice(0, toasts.length, ...toasts.filter((item) => item.type === 'error'));
    toasts.push({ id, type, message });
    setTimeout(() => dismiss(id), timeout);
}

export function dismiss(id) {
    const index = toasts.findIndex((t) => t.id === id);
    if (index !== -1) toasts.splice(index, 1);
}

export const toast = {
    success: (message) => push('success', message, 3500),
    error: (message) => push('error', message, 6000), // errors stay a little longer so they can be read
};
