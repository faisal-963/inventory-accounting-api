<script setup>
import { money, t } from '../kit/i18n';
import { splitAccount } from '../labels';
import AccountName from './AccountName.vue';

/**
 * Debit / credit lines of one journal entry, as returned by JournalEntryResource. The credited account
 * is set in from the inline start, as in a written journal, and an empty side stays empty.
 */
defineProps({ lines: { type: Array, required: true } });

const isCredit = (line) => Number(line.credit) > 0;
</script>

<template>
    <table class="data-table table-fixed">
        <thead>
            <tr>
                <th>{{ t('field.account') }}</th>
                <th class="num w-24 sm:w-28">{{ t('field.debit') }}</th>
                <th class="num w-24 sm:w-28">{{ t('field.credit') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="line in lines" :key="line.account">
                <td class="whitespace-normal!" :class="isCredit(line) ? 'ps-8!' : ''">
                    <AccountName v-bind="splitAccount(line.account)" />
                </td>
                <td class="num">{{ isCredit(line) ? '' : money(line.debit) }}</td>
                <td class="num">{{ isCredit(line) ? money(line.credit) : '' }}</td>
            </tr>
        </tbody>
    </table>
</template>
