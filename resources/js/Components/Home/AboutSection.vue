<script setup>
defineProps({ about: { type: String, default: null } });
</script>

<template>
    <section class="container-page grid gap-10 py-20 md:py-32 lg:grid-cols-12">
        <div class="lg:col-span-4">
            <p class="eyebrow flex items-center gap-3 text-accent"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $t('About') }}</p>
            <h2 class="mt-3 font-serif text-4xl leading-[1.1] font-medium tracking-tight md:text-5xl">{{ $t('About the contest') }}</h2>
        </div>
        <div class="lg:col-span-7 lg:col-start-6">
            <div v-if="about" class="prose-content text-lg text-ink/80 first-letter:float-left first-letter:mr-3 first-letter:font-serif first-letter:text-6xl first-letter:leading-none" v-html="about" />
            <p v-else class="text-lg text-muted">{{ $page.props.app.tagline }}</p>
        </div>
    </section>
</template>
