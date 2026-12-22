<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { api } from '../api';
import { auth } from '../auth';
import FormField from '../components/FormField.vue';
import BrandMark from '../kit/BrandMark.vue';
import { t } from '../kit/i18n';
import PrefsSwitch from '../kit/PrefsSwitch.vue';

const router = useRouter();
const form = reactive({ email: 'demo@example.com', password: 'password' });
const errors = ref({});
const message = ref('');
const loading = ref(false);

// Demo accounts created by DatabaseSeeder, one per role (password: "password").
const demoAccounts = [
    { role: 'admin', email: 'demo@example.com' },
    { role: 'storekeeper', email: 'storekeeper@example.com' },
    { role: 'accountant', email: 'accountant@example.com' },
    { role: 'viewer', email: 'viewer@example.com' },
];

function useDemo(email) {
    form.email = email;
    form.password = 'password';
    submit();
}

async function submit() {
    loading.value = true;
    errors.value = {};
    message.value = '';
    try {
        const { token } = await api.post('/login', { ...form, device_name: 'dashboard' });
        auth.setToken(token);
        auth.user = (await api.get('/me')).data;
        router.push({ name: auth.can('stock.view') ? 'dashboard' : 'forbidden' });
    } catch (e) {
        errors.value = e.errors ?? {};
        if (!Object.keys(errors.value).length) message.value = e.message;
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <main class="grid min-h-screen lg:grid-cols-[1.1fr_1fr]">
        <!-- What the app does, said with the identity itself: one bar, cut into pieces. -->
        <section class="flex flex-col justify-between gap-8 bg-piece p-6 text-on-piece sm:p-10 lg:p-14">
            <div class="flex items-center gap-3">
                <BrandMark class="h-9" />
                <p class="text-xl font-bold">{{ t('app.name') }}</p>
            </div>
            <p class="max-w-[24ch] text-2xl leading-snug font-bold sm:text-3xl lg:text-4xl lg:leading-snug">{{ t('app.tagline') }}</p>
            <ul class="hidden flex-col gap-1 lg:flex">
                <li v-for="(point, i) in ['fifo', 'ledger', 'roles']" :key="point" class="bg-on-piece/15 px-4 py-2.5" :style="{ width: `${100 - i * 14}%` }">
                    {{ t(`login.points.${point}`) }}
                </li>
            </ul>
        </section>

        <section class="flex flex-col p-6 sm:p-10">
            <div class="w-44 self-end border border-line"><PrefsSwitch /></div>
            <div class="m-auto w-full max-w-md py-8">
                <h1 class="text-3xl font-bold">{{ t('login.title') }}</h1>
                <p class="mt-1 mb-4 text-soft">{{ t('login.demo') }}</p>

                <div class="grid grid-cols-2 gap-1">
                    <button
                        v-for="account in demoAccounts"
                        :key="account.role"
                        type="button"
                        class="bg-panel px-4 py-3 text-start transition-transform hover:-translate-y-0.5 disabled:opacity-60"
                        :disabled="loading"
                        @click="useDemo(account.email)"
                    >
                        <span class="block font-semibold text-act">{{ t(`users.standard.${account.role}`) }}</span>
                        <span class="block text-sm text-soft">{{ t(`login.note.${account.role}`) }}</span>
                    </button>
                </div>

                <form class="mt-8 space-y-4" @submit.prevent="submit">
                    <p class="font-semibold">{{ t('login.orEmail') }}</p>
                    <FormField :label="t('field.email')" name="email" :errors="errors">
                        <input v-model="form.email" type="email" required autocomplete="username" class="input input-code" />
                    </FormField>
                    <FormField :label="t('field.password')" name="password" :errors="errors">
                        <input v-model="form.password" type="password" required autocomplete="current-password" class="input input-code" />
                    </FormField>
                    <p v-if="message" class="border-s-4 border-danger bg-danger/10 p-3" role="alert">{{ message }}</p>
                    <button :disabled="loading" class="btn w-full">{{ loading ? t('login.submitting') : t('login.submit') }}</button>
                </form>
            </div>
        </section>
    </main>
</template>
