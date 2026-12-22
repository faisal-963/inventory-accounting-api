<script setup>
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import BrandMark from './BrandMark.vue';
import PrefsSwitch from './PrefsSwitch.vue';
import { t } from './i18n';

/**
 * The frame every project shares: brand, navigation, language and theme, and the page itself.
 * `sections` = [{ heading, links: [{ to, label, badge?, current? }] }], already filtered by what the user may see.
 * `current` overrides the check below for pages whose address does not start with the link's (/deals/5 under /pipeline).
 * Slots: default (the page) and `account` (who is signed in).
 */
defineProps({ name: String, sections: { type: Array, default: () => [] } });
const emit = defineEmits(['find']);

const route = useRoute();
const menuOpen = ref(false); // small screens only
watch(() => route.fullPath, () => (menuOpen.value = false));

/** /companies/5 belongs to /companies; "/" only matches itself. */
const isCurrent = ({ to, current }) => current ?? (route.path === to || (to !== '/' && route.path.startsWith(`${to}/`)));
</script>

<template>
    <div class="min-h-screen lg:grid lg:grid-cols-[15.5rem_1fr]">
        <a href="#page" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:bg-panel focus:px-4 focus:py-2">{{ t('kit.skip') }}</a>

        <header class="flex items-center gap-3 border-b border-line bg-panel px-4 py-3 lg:hidden">
            <BrandMark class="h-7 text-piece" />
            <p class="me-auto font-bold">{{ name }}</p>
            <button type="button" class="btn-secondary py-1!" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">{{ t('kit.menu') }}</button>
        </header>

        <aside
            class="flex-col gap-5 border-line bg-panel p-3 lg:sticky lg:top-0 lg:flex lg:h-screen lg:overflow-y-auto lg:border-e"
            :class="menuOpen ? 'flex border-b' : 'hidden'"
        >
            <RouterLink to="/" class="hidden items-center gap-2.5 px-2.5 pt-2 lg:flex">
                <BrandMark class="h-7 text-piece" />
                <span class="text-lg leading-tight font-bold">{{ name }}</span>
            </RouterLink>

            <button type="button" class="flex items-center justify-between rounded-md border border-line px-3 py-1.5 text-soft hover:border-act hover:text-ink" @click="emit('find')">
                {{ t('kit.find') }}
                <kbd dir="ltr" class="border border-line px-1.5 font-mono text-xs">Ctrl K</kbd>
            </button>

            <nav class="space-y-4" :aria-label="t('kit.menu')">
                <div v-for="section in sections" :key="section.heading">
                    <p v-if="section.heading" class="mb-1 px-2.5 text-sm text-soft">{{ section.heading }}</p>
                    <RouterLink v-for="link in section.links" :key="link.to" :to="link.to" class="shell-link" :class="{ current: isCurrent(link) }" :aria-current="isCurrent(link) ? 'page' : undefined">
                        {{ link.label }}
                        <span v-if="link.badge" class="ms-auto min-w-6 bg-danger px-1.5 text-center text-sm font-semibold text-on-danger">{{ link.badge }}</span>
                    </RouterLink>
                </div>
            </nav>

            <div class="mt-auto space-y-3">
                <slot name="account" />
                <PrefsSwitch />
            </div>
        </aside>

        <main id="page" class="min-w-0 p-4 sm:p-6 lg:p-8">
            <slot />
        </main>
    </div>
</template>

<style>
.shell-link { display: flex; align-items: center; gap: .65rem; padding: .4rem .65rem; border-radius: 4px; transition: background .15s; }
.shell-link::before { content: ""; width: 5px; height: 1.05rem; background: var(--line); transition: height .2s, background .2s; }
.shell-link:hover { background: var(--paper); }
.shell-link:hover::before, .shell-link.current::before { background: var(--p); }
.shell-link.current { background: var(--paper); font-weight: 600; }
.shell-link.current::before { height: 1.5rem; }
</style>
