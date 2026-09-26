<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthCard from '@/Components/AuthCard.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusMessage from '@/Components/StatusMessage.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';

defineProps({ status: { type: String, default: null } });

const turnstile = ref(null);
const form = useForm({ email: '', 'cf-turnstile-response': '' });

function submit() {
    form.post(route('password.email'), {
        onFinish: () => turnstile.value?.reset(),
    });
}
</script>

<template>
    <Head title="Forgot password" />

    <AuthCard title="Forgot your password?" subtitle="Enter your email and we'll send you a reset link.">
        <StatusMessage :message="status" />

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <div>
                <InputLabel for="email" value="Email" />
                <TextInput id="email" v-model="form.email" type="email" autocomplete="username" autofocus required />
                <InputError :message="form.errors.email" />
            </div>

            <div>
                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                <InputError :message="form.errors['cf-turnstile-response']" />
            </div>

            <PrimaryButton :disabled="form.processing">Email reset link</PrimaryButton>
        </form>

        <p class="mt-6 text-center text-sm">
            <Link :href="route('login')" class="text-muted underline hover:text-ink">Back to log in</Link>
        </p>
    </AuthCard>
</template>
