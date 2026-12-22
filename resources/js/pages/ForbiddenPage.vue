<script setup>
import { auth } from '../auth';
import { t } from '../kit/i18n';
import { roleList } from '../labels';
</script>

<template>
    <div class="hatch flex min-h-[60vh] flex-col items-center justify-center gap-3 p-6 text-center">
        <h1 class="hatch-label text-2xl font-bold">{{ t('forbidden.title') }}</h1>
        <p class="hatch-label max-w-lg">{{ t('forbidden.text', { name: auth.user?.name, roles: roleList(auth.user) }) }}</p>
        <RouterLink v-if="auth.can('stock.view')" to="/" class="btn">{{ t('forbidden.home') }}</RouterLink>
    </div>
</template>
