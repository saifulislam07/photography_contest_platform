<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// Simple confirmation screen (e.g. after confirming an email subscription).
defineProps({
    title: { type: String, required: true },
    body: { type: String, default: '' },
});
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-xl px-4 py-24 text-center">
            <h1 class="font-serif text-4xl font-bold">{{ title }}</h1>
            <p v-if="body" class="mt-4 text-lg text-muted">{{ body }}</p>
            <Link :href="route('home')" class="mt-8 inline-block rounded-md bg-accent px-6 py-3 font-semibold text-white hover:bg-accent-dark">
                {{ $t('Back to the home page') }}
            </Link>
        </section>
    </PublicLayout>
</template>
