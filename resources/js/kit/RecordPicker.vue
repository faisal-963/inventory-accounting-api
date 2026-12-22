<script setup>
import { nextTick, ref, watch } from 'vue';
import { t } from './i18n';

/**
 * A field for choosing one record out of many (a product, a customer…). Click it or start typing:
 * the server searches, so ten records and ten thousand behave the same. Use a plain <select> for
 * short, fixed lists.
 *
 * `search(term)` returns a promise of [{ value, label, hint? }]; an empty term asks for the first few.
 * `text` is the name of the value the form starts with. `none` adds a first choice that clears the field.
 * @choose hands over the whole option, including anything extra the search put in it.
 */
const props = defineProps({
    search: { type: Function, required: true },
    text: { type: String, default: '' },
    none: { type: String, default: '' },
    placeholder: String,
    required: Boolean,
});
const model = defineModel({ type: [String, Number], default: '' });
const emit = defineEmits(['choose']);
defineOptions({ inheritAttrs: false });

const listId = `picker-${Math.random().toString(36).slice(2, 8)}`;
const input = ref(null);
const list = ref(null);
const chosen = ref(props.text); // the name of the current value
const typed = ref(null); // the search term, or null while the field shows the current value
const options = ref([]);
const active = ref(0);
const open = ref(false);
const loading = ref(false);
let enterPressed = false; // Enter came before the answer: choose the first match as soon as it arrives

watch(() => props.text, (text) => (chosen.value = text));
watch(model, (value) => value === '' && (chosen.value = ''));
defineExpose({ focus: () => input.value.focus() });

let timer;
let latest = 0; // an answer to an older term must not replace a newer one
async function load(term) {
    const ticket = ++latest;
    loading.value = true;
    const found = await props.search(term).catch(() => []);
    if (ticket !== latest) return;
    options.value = props.none && !term ? [{ value: '', label: props.none }, ...found] : found;
    active.value = 0;
    loading.value = false;
    if (enterPressed) choose(found[0]);
    enterPressed = false;
}

function show() {
    if (open.value) return;
    open.value = true;
    options.value = [];
    input.value.select(); // typing replaces the current name
    load('');
}

function onInput(event) {
    typed.value = event.target.value;
    enterPressed = false;
    open.value = true;
    loading.value = true;
    clearTimeout(timer);
    timer = setTimeout(() => load(typed.value?.trim() ?? ''), 200);
}

/** Leaving without a choice keeps the value as it was. */
function close() {
    clearTimeout(timer);
    latest++;
    enterPressed = false;
    open.value = false;
    typed.value = null;
}

function choose(option) {
    if (!option) return;
    model.value = option.value;
    chosen.value = option.value === '' ? '' : option.label;
    close();
    emit('choose', option);
}

async function onKeydown(event) {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!open.value) return show();
        const count = options.value.length || 1;
        active.value = (active.value + (event.key === 'ArrowDown' ? 1 : -1) + count) % count;
        await nextTick();
        list.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
    } else if (open.value && event.key === 'Enter') {
        event.preventDefault(); // choose, do not send the form
        if (!loading.value) choose(options.value[active.value]);
        else enterPressed = Boolean(typed.value?.trim());
    } else if (open.value && event.key === 'Escape') {
        event.stopPropagation(); // close the list, not the dialog around it
        close();
    }
}
</script>

<template>
    <span class="relative block">
        <input
            ref="input"
            v-bind="$attrs"
            class="input picker"
            :value="typed ?? chosen"
            role="combobox"
            autocomplete="off"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-activedescendant="open && options.length ? `${listId}-${active}` : undefined"
            :placeholder="placeholder ?? t('kit.pick')"
            :required="required"
            @click="show"
            @input="onInput"
            @keydown="onKeydown"
            @blur="close"
        />
        <!-- prevent: a click in the list must neither take the focus nor reach the <label> around the field -->
        <ul v-if="open" :id="listId" ref="list" role="listbox" class="picker-list" @mousedown.prevent @click.prevent>
            <li
                v-for="(option, i) in options"
                :id="`${listId}-${i}`"
                :key="option.value"
                role="option"
                :aria-selected="i === active"
                class="flex cursor-pointer items-baseline justify-between gap-4 rounded-md px-3 py-1.5"
                :class="i === active ? 'bg-act text-on-act' : ''"
                @mousemove="active = i"
                @click="choose(option)"
            >
                <span class="min-w-0"><bdi>{{ option.label }}</bdi></span>
                <span v-if="option.hint" class="shrink-0 text-sm" :class="i === active ? '' : 'text-soft'">{{ option.hint }}</span>
            </li>
            <li v-if="!options.length" class="px-3 py-1.5 text-soft">{{ t(loading ? 'kit.searching' : 'kit.nothing') }}</li>
        </ul>
    </span>
</template>

<style scoped>
.picker { text-overflow: ellipsis; }
.picker-list {
    position: absolute; z-index: 20; inset-inline: 0; margin-top: 2px; padding: 4px; max-height: 17rem; overflow-y: auto; font-weight: 400;
    background: var(--panel); border: 1px solid var(--line); border-radius: 4px; box-shadow: 0 14px 28px -14px rgb(0 0 0 / .45);
}
</style>
