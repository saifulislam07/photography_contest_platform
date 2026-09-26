<script setup>
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
</script>

<template>
    <Head title="Home" />

    <PublicLayout>
        <!-- Phase 6 replaces this with phase-aware sections. -->
        <section class="mx-auto max-w-7xl px-4 py-24 text-center md:px-8">
            <h1 class="font-serif text-4xl font-bold md:text-6xl">
                {{ $page.props.app.name }}
            </h1>
            <p class="mx-auto mt-6 max-w-xl text-lg text-muted">
                An international photography contest. Details coming soon.
            </p>
        </section>
    </PublicLayout>
</template>
