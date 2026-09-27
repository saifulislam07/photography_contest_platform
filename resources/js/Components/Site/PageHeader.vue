<script setup>
defineProps({
    title: { type: String, required: true },
    lead: { type: String, default: '' },
    eyebrow: { type: String, default: '' },
});
</script>

<template>
    <header class="border-b border-line bg-white">
        <div class="mx-auto max-w-7xl px-4 py-12 md:px-8 md:py-16">
            <p v-if="eyebrow" class="text-sm font-semibold tracking-wide text-accent uppercase">{{ eyebrow }}</p>
            <h1 class="mt-1 font-serif text-4xl font-bold md:text-5xl">{{ title }}</h1>
            <p v-if="lead" class="mt-4 max-w-2xl text-lg text-muted">{{ lead }}</p>
            <slot />
        </div>
    </header>
</template>
