<script setup>
defineProps({ about: { type: String, default: null } });
</script>

<template>
    <section class="mx-auto max-w-3xl px-4 py-16 md:py-24">
        <h2 class="font-serif text-3xl font-bold md:text-4xl">{{ $t('About the contest') }}</h2>
        <div v-if="about" class="prose-content mt-6 text-lg" v-html="about" />
        <p v-else class="mt-6 text-lg text-muted">{{ $page.props.app.tagline }}</p>
    </section>
</template>
