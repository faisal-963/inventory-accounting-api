<script setup>
import { t } from '../kit/i18n';
import { dismiss, toasts } from '../toast';
</script>

<template>
    <Teleport to="body">
        <div class="pointer-events-none fixed end-4 bottom-4 z-50 flex w-[min(24rem,100vw-2rem)] flex-col gap-1" aria-live="polite">
            <TransitionGroup
                enter-from-class="translate-y-3 opacity-0"
                leave-to-class="opacity-0"
                enter-active-class="transition duration-200"
                leave-active-class="transition duration-200"
            >
                <div
                    v-for="item in toasts"
                    :key="item.id"
                    class="pointer-events-auto flex items-start gap-3 border-s-[6px] bg-ink px-4 py-3 text-paper"
                    :class="item.type === 'success' ? 'border-act' : 'border-danger'"
                    :role="item.type === 'error' ? 'alert' : 'status'"
                >
                    <p class="flex-1">{{ item.message }}</p>
                    <button type="button" class="text-xl leading-none opacity-70 hover:opacity-100" :aria-label="t('common.dismiss')" @click="dismiss(item.id)">&times;</button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>
