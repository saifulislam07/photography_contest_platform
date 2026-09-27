<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AuthCard from '@/Components/AuthCard.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const useRecovery = ref(false);
const codeInput = ref(null);
const recoveryInput = ref(null);

const form = useForm({ code: '', recovery_code: '' });

// People sometimes paste the setup key (letters) instead of the 6-digit code.
const looksLikeKey = computed(() => /[a-z]/i.test(form.code) && form.code.replace(/\s/g, '').length >= 12);

async function toggle() {
    useRecovery.value = !useRecovery.value;
    form.clearErrors();
    form.reset();
    await nextTick();
    (useRecovery.value ? recoveryInput : codeInput).value?.focus();
}

function submit() {
    if (!useRecovery.value && looksLikeKey.value) return;

    form.transform((data) => (useRecovery.value ? { recovery_code: data.recovery_code } : { code: data.code }))
        .post(route('two-factor.login.store'), {
            onFinish: () => form.reset(),
        });
}
</script>

<template>
    <AuthCard
        title="Two-factor authentication"
        :subtitle="
            useRecovery
                ? 'Enter one of your emergency recovery codes.'
                : 'Enter the 6-digit code from your authenticator app.'
        "
    >
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <div v-if="!useRecovery">
                <InputLabel for="code" :value="$t('Code')" />
                <TextInput
                    id="code"
                    ref="codeInput"
                    v-model="form.code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="32"
                    placeholder="123456"
                    autofocus
                />
                <p v-if="looksLikeKey" class="mt-2 border-l-2 border-amber-600 bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">
                    {{ $t('That looks like the setup key. Add it to your authenticator app, then type the 6-digit code the app shows here.') }}
                </p>
                <InputError v-else :message="form.errors.code" />
            </div>

            <div v-else>
                <InputLabel for="recovery_code" :value="$t('Recovery code')" />
                <TextInput id="recovery_code" ref="recoveryInput" v-model="form.recovery_code" type="text" autocomplete="one-time-code" />
                <InputError :message="form.errors.recovery_code" />
            </div>

            <PrimaryButton :disabled="form.processing">{{ $t('Log in') }}</PrimaryButton>
        </form>

        <p class="mt-6 text-center text-sm">
            <button type="button" class="text-muted underline hover:text-ink" @click="toggle">
                {{ $t(useRecovery ? 'Use an authentication code' : 'Use a recovery code') }}
            </button>
        </p>
    </AuthCard>
</template>
