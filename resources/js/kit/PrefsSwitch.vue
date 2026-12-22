<script setup>
import { t } from './i18n';
import { prefs } from './prefs';

/** Language and theme buttons. The language button names the other language, in that language. */
const themes = ['auto', 'light', 'dark'];
const icons = { auto: 'M12 3a9 9 0 1 0 0 18zM12 3a9 9 0 0 1 0 18', light: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2', dark: 'M20 14A8 8 0 1 1 10 4a7 7 0 0 0 10 10z' };

const nextTheme = () => (prefs.theme = themes[(themes.indexOf(prefs.theme) + 1) % themes.length]);
const other = () => (prefs.locale === 'ar' ? 'en' : 'ar');
</script>

<template>
    <div class="pieces text-sm">
        <button type="button" class="flex-1 bg-paper px-3 py-1.5 font-semibold text-ink hover:text-act" :lang="other()" @click="prefs.locale = other()">
            {{ prefs.locale === 'ar' ? 'English' : 'العربية' }}
        </button>
        <button type="button" class="bg-paper px-3 py-1.5 text-ink hover:text-act" :title="t(`kit.theme.${prefs.theme}`)" :aria-label="t(`kit.theme.${prefs.theme}`)" @click="nextTheme">
            <svg viewBox="0 0 24 24" class="h-4 w-4" :fill="prefs.theme === 'dark' ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="icons[prefs.theme]" /></svg>
        </button>
    </div>
</template>
