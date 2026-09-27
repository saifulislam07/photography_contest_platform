<script setup>
import { Link } from '@inertiajs/vue3';
import UserLayout from '@/Layouts/UserLayout.vue';

defineProps({
    section: { type: String, required: true },
    title: { type: String, required: true },
});
</script>

<template>
    <UserLayout :title="title">
        <div class="rounded-xl border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl font-bold">{{ $t('Coming soon') }}</p>
            <p class="mx-auto mt-2 max-w-md text-muted">{{ $t('This part of your account is being built and will be available before it is needed.') }}</p>
            <Link :href="route('account.dashboard')" class="mt-6 inline-block text-sm font-medium text-accent underline">{{ $t('Back to the dashboard') }}</Link>
        </div>
    </UserLayout>
</template>
