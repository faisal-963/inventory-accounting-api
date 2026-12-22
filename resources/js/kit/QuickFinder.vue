<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { t } from './i18n';

/**
 * Ctrl+K from anywhere: type part of a page, an action or a record, press Enter.
 *
 * `commands` = [{ label, hint?, run }] is filtered here. `search(term)` is optional and returns a
 * promise of more commands of the same shape (customers, products…); it is only asked for two or
 * more characters, after a short pause, and late answers for an older term are dropped.
 */
const props = defineProps({ commands: { type: Array, required: true }, search: Function });

const dialog = ref(null);
const term = ref('');
const found = ref([]);
const active = ref(0);
const searching = ref(false); // "Nothing found" would be wrong while the server is still looking

const fold = (text) => text.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[\u064B-\u0652]/g, '');
const results = computed(() => {
    const query = fold(term.value.trim());
    return [...props.commands.filter((command) => fold(command.label).includes(query)), ...found.value].slice(0, 12);
});

let enterPressed = false; // Enter came before the answer: open the first match as soon as it arrives
let timer;
watch(term, (value) => {
    active.value = 0;
    enterPressed = false;
    clearTimeout(timer);
    found.value = [];
    searching.value = false;
    const query = value.trim();
    if (!props.search || query.length < 2) return;
    searching.value = true;
    timer = setTimeout(async () => {
        const records = await props.search(query).catch(() => []);
        if (term.value.trim() !== query) return;
        found.value = records;
        searching.value = false;
        if (enterPressed && dialog.value?.open) run(results.value[0]);
        enterPressed = false;
    }, 200);
});

function open() {
    if (dialog.value.open) return;
    term.value = '';
    dialog.value.showModal();
}

function run(command) {
    if (!command) return;
    dialog.value.close();
    command.run();
}

function onEnter() {
    enterPressed = searching.value && !results.value.length;
    run(results.value[active.value]);
}

async function step(by) {
    active.value = (active.value + by + results.value.length) % (results.value.length || 1);
    await nextTick();
    dialog.value.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest' });
}

function onKeydown(event) {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open();
    }
}
onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));

defineExpose({ open });
</script>

<template>
    <dialog ref="dialog" class="mx-auto mt-[12vh] w-[min(34rem,92vw)] rounded-xl bg-panel text-ink shadow-2xl backdrop:bg-black/45" @click.self="dialog.close()">
        <input
            v-model="term"
            role="combobox"
            aria-expanded="true"
            aria-controls="finder-results"
            :aria-activedescendant="results.length ? `finder-${active}` : undefined"
            :placeholder="t('kit.findHint')"
            :aria-label="t('kit.find')"
            class="w-full border-b border-line bg-transparent px-5 py-4 text-lg outline-0! placeholder:text-soft"
            @keydown.down.prevent="step(1)"
            @keydown.up.prevent="step(-1)"
            @keydown.enter.prevent="onEnter"
        />
        <ul id="finder-results" role="listbox" class="max-h-[50vh] overflow-y-auto p-2">
            <li
                v-for="(command, i) in results"
                :id="`finder-${i}`"
                :key="i"
                role="option"
                :aria-selected="i === active"
                class="flex cursor-pointer items-center justify-between gap-4 rounded-md px-3 py-2"
                :class="i === active ? 'bg-act text-on-act' : ''"
                @mousemove="active = i"
                @click="run(command)"
            >
                <span class="truncate">{{ command.label }}</span>
                <span v-if="command.hint" class="shrink-0 text-sm" :class="i === active ? '' : 'text-soft'">{{ command.hint }}</span>
            </li>
            <li v-if="!results.length" class="hatch p-6 text-center"><span class="hatch-label">{{ t(searching ? 'kit.searching' : 'kit.nothing') }}</span></li>
        </ul>
    </dialog>
</template>
