import { reactive, ref, watch } from 'vue';

/**
 * Language and theme, remembered in this browser. The inline script in prefs.blade.php applies
 * the same values before the page is painted, so nothing flashes; this module keeps them in step.
 */
const read = (key, allowed, fallback) => {
    const value = localStorage.getItem(key);
    return allowed.includes(value) ? value : fallback;
};

export const prefs = reactive({
    locale: read('locale', ['en', 'ar'], navigator.language?.startsWith('ar') ? 'ar' : 'en'),
    theme: read('theme', ['auto', 'light', 'dark'], 'auto'),
});

const systemDark = window.matchMedia('(prefers-color-scheme: dark)');

/** What is on screen now: 'light' or 'dark'. Until somebody presses the button, 'auto' follows the device. */
export const shownTheme = ref('light');

/** Always to the other one of the two, so every press can be seen. */
export const switchTheme = () => (prefs.theme = shownTheme.value === 'dark' ? 'light' : 'dark');

function apply() {
    const root = document.documentElement;
    root.lang = prefs.locale;
    root.dir = prefs.locale === 'ar' ? 'rtl' : 'ltr';
    shownTheme.value = prefs.theme === 'auto' ? (systemDark.matches ? 'dark' : 'light') : prefs.theme;
    root.dataset.theme = shownTheme.value;
    localStorage.setItem('locale', prefs.locale);
    localStorage.setItem('theme', prefs.theme);
}

watch(prefs, apply, { immediate: true });
systemDark.addEventListener('change', apply);
