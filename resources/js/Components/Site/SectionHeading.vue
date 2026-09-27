<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    eyebrow: { type: String, default: '' },
    lead: { type: String, default: '' },
    linkHref: { type: String, default: '' },
    linkLabel: { type: String, default: '' },
});
</script>

<template>
    <div class="mb-10 flex flex-wrap items-end justify-between gap-x-8 gap-y-4 md:mb-14">
        <div class="max-w-2xl">
            <p v-if="eyebrow" class="eyebrow flex items-center gap-3 text-accent">
                <span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ eyebrow }}
            </p>
            <h2 class="mt-3 font-serif text-4xl leading-[1.1] font-medium tracking-tight md:text-5xl">{{ title }}</h2>
            <p v-if="lead" class="mt-4 text-lg text-muted">{{ lead }}</p>
        </div>
        <Link v-if="linkHref" :href="linkHref" class="group eyebrow inline-flex items-center gap-2 border-b border-ink pb-1 text-ink hover:border-accent hover:text-accent">
            {{ linkLabel }}
            <span aria-hidden="true" class="transition-transform group-hover:translate-x-1">&rarr;</span>
        </Link>
    </div>
</template>
