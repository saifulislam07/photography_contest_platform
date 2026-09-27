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
        <section class="mx-auto max-w-2xl px-5 py-24 text-center md:py-36">
            <h1 class="font-serif text-5xl font-medium tracking-tight">{{ title }}</h1>
            <p v-if="body" class="mt-4 text-lg text-muted">{{ body }}</p>
            <Link :href="route('home')" class="btn mt-10 bg-ink text-white hover:bg-accent">
                {{ $t('Back to the home page') }}
            </Link>
        </section>
    </PublicLayout>
</template>
