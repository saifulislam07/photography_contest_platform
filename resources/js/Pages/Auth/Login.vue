<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthCard from '@/Components/AuthCard.vue';
import Divider from '@/Components/Divider.vue';
import GoogleButton from '@/Components/GoogleButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusMessage from '@/Components/StatusMessage.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';

defineProps({
    status: { type: String, default: null },
    canResetPassword: { type: Boolean, default: true },
    // True after repeated failed logins from this IP.
    turnstileRequired: { type: Boolean, default: false },
});

const turnstile = ref(null);

const form = useForm({
    email: '',
    password: '',
    remember: false,
    'cf-turnstile-response': '',
});

function submit() {
    form.post(route('login.store'), {
        onFinish: () => {
            form.reset('password');
            turnstile.value?.reset();
        },
    });
}
</script>

<template>
    <AuthCard title="Log in" subtitle="Welcome back. Log in to manage your entries.">
        <StatusMessage :message="status" />

        <GoogleButton />
        <Divider />

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" v-model="form.email" type="email" autocomplete="username" autofocus required />
                <InputError :message="form.errors.email" />
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <InputLabel for="password" :value="$t('Password')" />
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="mb-1 text-sm text-muted underline hover:text-ink"
                    >
                        {{ $t('Forgot password?') }}
                    </Link>
                </div>
                <TextInput id="password" v-model="form.password" type="password" autocomplete="current-password" required />
                <InputError :message="form.errors.password" />
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input v-model="form.remember" type="checkbox" class="rounded border-line text-accent" />
                {{ $t('Remember me') }}
            </label>

            <div v-if="turnstileRequired">
                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                <InputError :message="form.errors['cf-turnstile-response']" />
            </div>

            <PrimaryButton :disabled="form.processing">{{ $t('Log in') }}</PrimaryButton>
        </form>

        <p class="mt-6 text-center text-sm text-muted">
            {{ $t('New here?') }}
            <Link :href="route('register')" class="font-medium text-ink underline">{{ $t('Create an account') }}</Link>
        </p>
    </AuthCard>
</template>
