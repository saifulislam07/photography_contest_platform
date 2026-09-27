<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ctaFor } from '@/utils/phaseCta';

// Full-bleed photo hero (photo from admin → Branding, else the first category cover)
// with the edition's key figures underneath.
defineProps({ hero: { type: Object, default: null } });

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
    <section class="relative isolate flex min-h-136 items-end overflow-hidden bg-ink text-white md:min-h-[calc(100svh-4.5rem)]">
        <img
            v-if="hero?.image"
            :src="hero.image"
            alt=""
            class="absolute inset-0 -z-10 size-full object-cover"
            fetchpriority="high"
            decoding="async"
        />
        <div class="absolute inset-0 -z-10 bg-linear-to-t from-black/80 via-black/30 to-black/5" aria-hidden="true"></div>
        <div class="absolute inset-0 -z-10 bg-linear-to-r from-black/40 to-transparent" aria-hidden="true"></div>

        <div class="container-page pt-32 pb-12 md:pb-20">
            <p class="eyebrow flex items-center gap-3 text-white/85">
                <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>{{ $t(copy.kicker) }}
            </p>
            <h1 class="mt-5 max-w-5xl font-serif text-5xl leading-[1.02] font-medium tracking-tight sm:text-6xl md:text-8xl">
                {{ edition?.name ?? $page.props.app.name }}
            </h1>
            <p class="mt-6 max-w-xl text-lg text-white/85 md:text-xl">
                {{ $page.props.app.tagline && !edition ? $page.props.app.tagline : $t(copy.lead) }}
            </p>
            <div class="mt-10 flex flex-wrap gap-3">
                <Link :href="cta.href" class="btn bg-white text-ink hover:bg-accent hover:text-white">
                    {{ $t(cta.label) }} <span aria-hidden="true">&rarr;</span>
                </Link>
                <Link :href="route('categories.index')" class="btn border border-white/50 text-white hover:border-white hover:bg-white/10">
                    {{ $t('See the categories') }}
                </Link>
            </div>

            <dl v-if="hero?.highlights?.length" class="mt-12 flex max-w-3xl flex-wrap gap-x-10 gap-y-5 border-t border-white/25 pt-6 sm:gap-x-16 md:mt-20">
                <div v-for="item in hero.highlights" :key="item.label" class="flex flex-col-reverse">
                    <dt class="eyebrow mt-1 text-white/70">{{ item.label }}</dt>
                    <dd class="font-serif text-2xl whitespace-nowrap tabular-nums sm:text-3xl md:text-4xl">{{ item.value }}</dd>
                </div>
            </dl>
        </div>
    </section>
</template>
