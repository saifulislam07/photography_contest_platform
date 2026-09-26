<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AuthCard from '@/Components/AuthCard.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

const form = useForm({ password: '' });

function submit() {
    form.post(route('password.confirm.store'), {
        onFinish: () => form.reset(),
    });
}
</script>

<template>
    <Head title="Confirm password" />

    <AuthCard title="Confirm your password" subtitle="This is a secure area. Please confirm your password to continue.">
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <div>
                <InputLabel for="password" value="Password" />
                <TextInput id="password" v-model="form.password" type="password" autocomplete="current-password" autofocus required />
                <InputError :message="form.errors.password" />
            </div>

            <PrimaryButton :disabled="form.processing">Confirm</PrimaryButton>
        </form>
    </AuthCard>
</template>
