<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    eyebrow: { type: String, default: '' },
    linkHref: { type: String, default: '' },
    linkLabel: { type: String, default: '' },
});
</script>

<template>
    <div class="mb-8 flex flex-wrap items-end justify-between gap-4">
        <div>
            <p v-if="eyebrow" class="text-sm font-semibold tracking-wide text-accent uppercase">{{ eyebrow }}</p>
            <h2 class="mt-1 font-serif text-3xl font-bold md:text-4xl">{{ title }}</h2>
        </div>
        <Link v-if="linkHref" :href="linkHref" class="text-sm font-medium text-ink underline underline-offset-4 hover:text-accent">
            {{ linkLabel }} &rarr;
        </Link>
    </div>
</template>
