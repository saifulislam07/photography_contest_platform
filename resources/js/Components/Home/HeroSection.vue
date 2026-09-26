<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ctaFor } from '@/utils/phaseCta';

const page = usePage();
const edition = computed(() => page.props.edition);
const cta = computed(() => ctaFor(page));

const copy = computed(() => {
    const phase = edition.value?.phase ?? 'draft';
    if (phase === 'announced') return { kicker: 'Coming soon', lead: 'Entries open soon. Be the first to know.' };
    if (['early_bird', 'regular', 'late'].includes(phase)) return { kicker: 'Now open for entries', lead: 'Show the world how you see it. Enter your best work.' };
    return { kicker: 'International photography contest', lead: 'An international photography contest. Details coming soon.' };
});
</script>

<template>
    <section class="relative overflow-hidden bg-ink text-white">
        <div class="mx-auto max-w-7xl px-4 py-20 md:px-8 md:py-32">
            <p class="text-sm font-semibold tracking-widest text-white/70 uppercase">{{ $t(copy.kicker) }}</p>
            <h1 class="mt-4 max-w-4xl font-serif text-4xl leading-tight font-bold sm:text-5xl md:text-7xl">
                {{ edition?.name ?? $page.props.app.name }}
            </h1>
            <p class="mt-6 max-w-2xl text-lg text-white/80 md:text-xl">
                {{ $page.props.app.tagline && !edition ? $page.props.app.tagline : $t(copy.lead) }}
            </p>
            <div class="mt-10 flex flex-wrap gap-4">
                <Link :href="cta.href" class="rounded-md bg-accent px-6 py-3 text-base font-semibold text-white hover:bg-accent-dark">
                    {{ $t(cta.label) }}
                </Link>
                <Link :href="route('categories.index')" class="rounded-md border border-white/30 px-6 py-3 text-base font-semibold hover:bg-white/10">
                    {{ $t('See the categories') }}
                </Link>
            </div>
        </div>
    </section>
</template>
