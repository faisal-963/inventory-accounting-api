<script setup>
import { t } from '../kit/i18n';

/** Cancel and Save at the end of every form in a dialog. */
defineProps({ saving: Boolean });
defineEmits(['cancel']);
</script>

<template>
    <div class="flex justify-end gap-2 pt-2">
        <button type="button" class="btn-secondary" @click="$emit('cancel')">{{ t('common.cancel') }}</button>
        <button class="btn" :disabled="saving">{{ saving ? t('common.saving') : t('common.save') }}</button>
    </div>
</template>
