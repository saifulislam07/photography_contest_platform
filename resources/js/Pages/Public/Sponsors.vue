<script setup>
import { onMounted } from 'vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// Every visible sponsor of the edition, grouped by tier (Phase 19).
const props = defineProps({
    intro: { type: String, default: null },
    tiers: { type: Array, required: true },
});

// Counts one impression per sponsor listed here (no visitor data).
onMounted(() => {
    const slugs = props.tiers.flatMap((tier) => tier.sponsors.map((s) => s.slug));
    if (!slugs.length) return;
    const body = JSON.stringify({ placement: 'sponsors_page', sponsors: slugs });
    try {
        navigator.sendBeacon?.(route('sponsors.impressions'), new Blob([body], { type: 'application/json' }));
    } catch {
        // best effort
    }
});
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="$page.props.edition?.name" :title="$t('Sponsors')" :lead="$t('The partners who make the contest possible.')" />

        <div class="container-page py-14 md:py-20">
            <div v-if="intro" class="prose-content mb-14 max-w-3xl text-lg text-muted" v-html="intro" />

            <p v-if="!tiers.length" class="text-muted">{{ $t('Our sponsors will be announced soon.') }}</p>

            <section v-for="(tier, index) in tiers" :key="tier.name" class="mb-16 grid gap-8 border-t border-ink pt-8 lg:grid-cols-12">
                <div class="lg:col-span-3">
                    <h2 class="font-serif text-3xl font-medium">{{ tier.name }}</h2>
                    <p v-if="tier.benefits" class="mt-3 text-sm whitespace-pre-line text-muted">{{ tier.benefits }}</p>
                </div>

                <div class="grid gap-6 lg:col-span-9" :class="index === 0 ? 'sm:grid-cols-2' : 'sm:grid-cols-2 xl:grid-cols-3'">
                    <article v-for="sponsor in tier.sponsors" :key="sponsor.slug" class="flex flex-col border border-line bg-white p-6">
                        <a :href="sponsor.hasWebsite ? route('sponsors.go', [sponsor.slug, 'sponsors_page']) : null"
                           :target="sponsor.hasWebsite ? '_blank' : null" rel="noopener sponsored"
                           class="flex items-center justify-center border-b border-line pb-6" :class="index === 0 ? 'h-40' : 'h-28'">
                            <img v-if="sponsor.logo" :src="sponsor.logo" :alt="sponsor.name" loading="lazy" class="max-h-full max-w-full object-contain" />
                            <span v-else class="font-serif text-2xl">{{ sponsor.name }}</span>
                        </a>
                        <h3 class="mt-5 font-serif text-xl">{{ sponsor.name }}</h3>
                        <div v-if="sponsor.description" class="prose-content mt-2 text-sm text-muted" v-html="sponsor.description" />
                        <a v-if="sponsor.hasWebsite" :href="route('sponsors.go', [sponsor.slug, 'sponsors_page'])" target="_blank" rel="noopener sponsored"
                           class="mt-auto pt-4 text-sm font-medium underline underline-offset-4 hover:text-accent">{{ $t('Visit website') }}</a>
                    </article>
                </div>
            </section>
        </div>
    </PublicLayout>
</template>
