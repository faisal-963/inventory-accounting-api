import { auth } from './auth';
import { t } from './kit/i18n';
import { prefs } from './kit/prefs';
import router from './router';

/**
 * Thin wrapper around fetch for the JSON API.
 * Adds the Bearer token, parses JSON, and turns error responses into ApiError
 * so pages can show validation messages next to the right field.
 */
export class ApiError extends Error {
    constructor(status, body) {
        super(messageFor(status, body));
        this.status = status;
        this.errors = body?.errors ?? {};
    }
}

/**
 * The API answers its own refusals in the language of Accept-Language. Laravel's built-in texts exist
 * only in English, so those are replaced here by status.
 */
function messageFor(status, body) {
    if (status === 401) return t('errors.unauthenticated');
    if (status === 403 && body?.message === 'This action is unauthorized.') return t('errors.forbidden');
    if (status === 404) return t('errors.notFound');
    if (status === 429) return t('errors.tooMany');
    if (status >= 500) return t('errors.server');
    return body?.message ?? t('errors.failed', { status });
}

async function request(method, url, data) {
    const response = await fetch(`/api${url}`, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'Accept-Language': prefs.locale,
            ...(auth.token ? { Authorization: `Bearer ${auth.token}` } : {}),
        },
        body: data ? JSON.stringify(data) : undefined,
    }).catch(() => {
        throw new Error(t('errors.network')); // fetch only rejects when no answer came back
    });

    const body = response.status === 204 ? null : await response.json().catch(() => null);

    if (response.status === 401 && url !== '/login') {
        auth.setToken(null);
        router.push({ name: 'login' });
    }

    if (!response.ok) {
        throw new ApiError(response.status, body);
    }

    return body;
}

export const api = {
    get: (url) => request('GET', url),
    post: (url, data) => request('POST', url, data),
    put: (url, data) => request('PUT', url, data),
    patch: (url, data) => request('PATCH', url, data),
    del: (url) => request('DELETE', url), // 204 No Content → null
};

/** Builds a query string, skipping empty filters: query({ search: '', page: 2 }) → "?page=2". */
export function query(params) {
    const entries = Object.entries(params)
        .filter(([, value]) => value !== '' && value !== null && value !== undefined && value !== false)
        .map(([key, value]) => [key, value === true ? '1' : String(value)]);

    return entries.length ? `?${new URLSearchParams(entries)}` : '';
}
