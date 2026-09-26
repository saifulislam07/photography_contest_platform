<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AuthCard from '@/Components/AuthCard.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusMessage from '@/Components/StatusMessage.vue';

const props = defineProps({ status: { type: String, default: null } });

const form = useForm({});
const sent = computed(() => props.status === 'verification-link-sent');

function resend() {
    form.post(route('verification.send'));
}
</script>

<template>
    <AuthCard
        title="Verify your email"
        subtitle="We sent a verification link to your email address. Click it to activate your account — you need a verified email before you can create entries."
    >
        <StatusMessage :message="sent ? $t('A new verification link has been sent to your email address.') : ''" />

        <form @submit.prevent="resend">
            <PrimaryButton :disabled="form.processing">{{ $t('Resend verification email') }}</PrimaryButton>
        </form>

        <p class="mt-6 text-center text-sm">
            <Link :href="route('logout')" method="post" as="button" class="text-muted underline hover:text-ink">
                {{ $t('Log out') }}
            </Link>
        </p>
    </AuthCard>
</template>
