<script>
import { shallowReactive } from 'vue';

// Shared by every Modal instance: the dialogs that are open, newest last. Only the newest reacts to
// Esc and to the keyboard, so Esc in a form opened from the product drawer leaves the drawer open.
const openModals = shallowReactive([]);

/** While a dialog is open, Tab must not wander into the page behind it. */
const syncPage = () => document.getElementById('shell')?.toggleAttribute('inert', openModals.length > 0);
</script>

<script setup>
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { t } from '../kit/i18n';

/**
 * Dialog rendered at the end of <body> (Teleport), so no parent's overflow or z-index can clip it.
 * Closes on Esc or a click on the dark overlay, focuses the first field when it opens and gives the
 * focus back when it closes. `drawer` makes it a panel at the inline end (used for product details).
 */
const props = defineProps({
    open: Boolean,
    title: String,
    wide: Boolean,
    drawer: Boolean,
});
const emit = defineEmits(['close']);
const body = ref(null);
const id = Symbol('modal');
let openedFrom = null;

function onKeydown(event) {
    if (event.key === 'Escape' && openModals.at(-1) === id) emit('close');
}

function untrack() {
    document.removeEventListener('keydown', onKeydown);
    const index = openModals.indexOf(id);
    if (index === -1) return;
    openModals.splice(index, 1);
    syncPage();
    openedFrom?.focus?.();
}

watch(
    () => props.open,
    async (open) => {
        if (!open) return untrack();
        openedFrom = document.activeElement;
        openModals.push(id);
        syncPage();
        document.addEventListener('keydown', onKeydown);
        await nextTick();
        body.value?.querySelector('input:not([disabled]), select:not([disabled]), textarea, button, a')?.focus();
    },
    { immediate: true },
);

onBeforeUnmount(untrack);
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
            enter-active-class="transition-opacity duration-150"
            leave-active-class="transition-opacity duration-150"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-40 flex bg-black/45"
                :class="drawer ? 'justify-end' : 'items-start justify-center overflow-y-auto p-4 sm:items-center'"
                :inert="openModals.at(-1) !== id"
                @mousedown.self="emit('close')"
            >
                <div
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    class="flex w-full flex-col bg-panel"
                    :class="drawer ? 'h-full max-w-2xl' : ['rounded-xl', wide ? 'max-w-2xl' : 'max-w-lg']"
                >
                    <header class="flex items-center justify-between gap-4 border-b border-line px-5 py-3">
                        <h2 class="text-lg font-bold">{{ title }}</h2>
                        <button type="button" class="px-2 text-2xl leading-none text-soft hover:text-ink" :aria-label="t('common.close')" @click="emit('close')">&times;</button>
                    </header>
                    <div ref="body" class="p-5" :class="drawer ? 'flex-1 overflow-y-auto' : ''">
                        <slot />
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
