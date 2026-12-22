<script setup>
import { accountName } from '../labels';

/** "1300 Inventory": the code first in both languages, with the translated name of a standard account. */
defineProps({ code: String, name: String });
</script>

<template>
    <span class="inline-flex items-baseline gap-2">
        <bdi class="text-soft tabular-nums">{{ code }}</bdi>
        <bdi>{{ accountName(code, name) }}</bdi>
    </span>
</template>
