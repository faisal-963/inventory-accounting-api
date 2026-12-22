import { reactive } from 'vue';

// The Sanctum token is kept in localStorage so a page refresh keeps the user signed in.
// The user (with roles and effective permissions) comes from GET /api/me.
const KEY = 'inventory_api_token';

export const auth = reactive({
    token: localStorage.getItem(KEY),
    user: null,

    get isLoggedIn() {
        return Boolean(this.token);
    },

    /** UI-side check only, to hide what the user may not do. The API enforces every permission itself. */
    can(permission) {
        return this.user?.permissions.includes(permission) ?? false;
    },

    setToken(token) {
        this.token = token;
        token ? localStorage.setItem(KEY, token) : localStorage.removeItem(KEY);
        if (!token) this.user = null;
    },
});
