<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AuthCard from '@/Components/AuthCard.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { formatDate } from '@/utils/dates';

defineProps({ versions: { type: Array, required: true } });

const form = useForm({ accept: false });
</script>

<template>
    <AuthCard title="We updated our terms" subtitle="Please review the changes and accept them to continue using your account.">
        <ul class="space-y-4">
            <li v-for="version in versions" :key="version.id" class="rounded-lg border border-line p-4">
                <p class="font-semibold">
                    {{ version.title }}
                    <span class="font-normal text-muted">· {{ $t('version :v', { v: version.version }) }} · {{ formatDate(version.publishedAt) }}</span>
                </p>
                <p v-if="version.summary" class="mt-2 text-sm text-muted">{{ version.summary }}</p>
                <a :href="version.url" target="_blank" rel="noopener" class="mt-2 inline-block text-sm text-accent underline">{{ $t('Read the full text') }}</a>
            </li>
        </ul>

        <form class="mt-6 space-y-4" @submit.prevent="form.post(route('account.terms.accept'))">
            <label class="flex items-start gap-2 text-sm">
                <input v-model="form.accept" type="checkbox" class="mt-0.5 rounded border-line text-accent" />
                <span>{{ $t('I have read and accept the updated terms.') }}</span>
            </label>
            <InputError :message="form.errors.accept" />
            <PrimaryButton :disabled="form.processing">{{ $t('Accept and continue') }}</PrimaryButton>
        </form>

        <p class="mt-6 text-center text-sm">
            <Link :href="route('logout')" method="post" as="button" class="text-muted underline hover:text-ink">{{ $t('Log out') }}</Link>
        </p>
    </AuthCard>
</template>
