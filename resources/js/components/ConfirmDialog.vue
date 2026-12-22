<script setup>
import { ref, watch } from 'vue';
import { t } from '../kit/i18n';
import Modal from './Modal.vue';

/**
 * "Are you sure?" dialog for deletes. It runs `action` itself so it can show the API's answer:
 * if the server refuses (409 "Category still has products"), the reason appears inside the dialog.
 * Emits `done` after a successful action, then `close`.
 */
const props = defineProps({
    open: Boolean,
    title: String,
    message: String,
    action: { type: Function, required: true },
});
const emit = defineEmits(['close', 'done']);

const busy = ref(false);
const error = ref('');

watch(
    () => props.open,
    (open) => {
        if (open) error.value = '';
    },
);

async function confirm() {
    busy.value = true;
    error.value = '';
    try {
        await props.action();
        emit('done');
        emit('close');
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Modal :open="open" :title="title" @close="emit('close')">
        <p>{{ message }}</p>
        <p v-if="error" class="mt-4 border-s-4 border-danger bg-danger/10 p-3" role="alert">{{ error }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="emit('close')">{{ error ? t('common.close') : t('common.cancel') }}</button>
            <button v-if="!error" type="button" class="btn-danger" :disabled="busy" @click="confirm">
                {{ busy ? t('common.working') : t('common.delete') }}
            </button>
        </div>
    </Modal>
</template>
