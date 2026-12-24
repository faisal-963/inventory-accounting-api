<script setup>
import { t } from '../../kit/i18n';
import Card from '../Card.vue';
import EmptyState from '../EmptyState.vue';

/**
 * The frame of every report: title, one line that says how to read it, and the export button.
 * `report` comes from useReport(); the slot is only drawn once there is something to show.
 */
defineProps({ title: String, hint: String, report: { type: Object, required: true }, empty: String, isEmpty: Boolean });
defineEmits(['export']);
</script>

<template>
    <Card :title="title">
        <template #action>
            <div class="flex flex-wrap items-center gap-2">
                <slot name="filters" />
                <button v-if="report.data && !isEmpty" type="button" class="btn-secondary py-1!" @click="$emit('export')">{{ t('common.export') }}</button>
            </div>
        </template>
        <p v-if="hint" class="mb-4 text-soft">{{ hint }}</p>
        <EmptyState v-if="report.error" error :title="t('reports.loadFailed')" :message="report.error">
            <button class="btn-secondary" @click="report.load">{{ t('common.retry') }}</button>
        </EmptyState>
        <p v-else-if="!report.data" class="text-soft">{{ t('common.loading') }}</p>
        <EmptyState v-else-if="isEmpty" :title="empty" />
        <slot v-else />
    </Card>
</template>
