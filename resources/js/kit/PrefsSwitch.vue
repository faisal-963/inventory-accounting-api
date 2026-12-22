<script setup>
import { t } from './i18n';
import { prefs, shownTheme, switchTheme } from './prefs';

/** Language and theme buttons. Each shows where it leads: the other language in that language, and a moon or a sun. */
const MOON = 'M20 14A8 8 0 1 1 10 4a7 7 0 0 0 10 10z';
const SUN = 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2';

const other = () => (prefs.locale === 'ar' ? 'en' : 'ar');
</script>

<template>
    <div class="pieces text-sm">
        <button type="button" class="flex-1 bg-paper px-3 py-1.5 font-semibold text-ink hover:text-act" :lang="other()" @click="prefs.locale = other()">
            {{ prefs.locale === 'ar' ? 'English' : 'العربية' }}
        </button>
        <button type="button" class="bg-paper px-3 py-1.5 text-ink hover:text-act" :title="t(`kit.theme.${shownTheme}`)" :aria-label="t(`kit.theme.${shownTheme}`)" @click="switchTheme">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="shownTheme === 'dark' ? SUN : MOON" /></svg>
        </button>
    </div>
</template>
