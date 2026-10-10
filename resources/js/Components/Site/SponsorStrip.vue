<script setup>
import { computed, onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Sponsors of the active edition shown at one placement (Phase 19). Clicks go
// through /go/s/… and the strip reports what it showed to /go/i — counts only.
const props = defineProps({
    placement: { type: String, required: true },
    // "strip": a band between sections; "compact": small logos (footer, panels).
    variant: { type: String, default: 'strip' },
    title: { type: String, default: '' },
});

const sponsors = computed(() => (usePage().props.sponsors ?? []).filter((sponsor) => (sponsor.placements ?? []).includes(props.placement)));

onMounted(() => {
    if (!sponsors.value.length || typeof navigator === 'undefined') return;
    const body = JSON.stringify({ placement: props.placement, sponsors: sponsors.value.map((s) => s.slug) });
    try {
        const sent = navigator.sendBeacon?.(route('sponsors.impressions'), new Blob([body], { type: 'application/json' }));
        if (!sent) fetch(route('sponsors.impressions'), { method: 'POST', body, headers: { 'Content-Type': 'application/json' }, keepalive: true });
    } catch {
        // counting is best effort
    }
});
</script>

<template>
    <section v-if="sponsors.length && variant === 'strip'" class="border-t border-line bg-white py-10" :aria-label="$t('Sponsors')">
        <p class="eyebrow mb-6 text-center text-muted">{{ title || $t('With the support of') }}</p>
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-x-12 gap-y-8 px-4 md:px-8">
            <a v-for="sponsor in sponsors" :key="sponsor.slug" :href="route('sponsors.go', [sponsor.slug, placement])"
               target="_blank" rel="noopener sponsored" :title="sponsor.name" class="group">
                <img v-if="sponsor.logo" :src="sponsor.logo" :alt="sponsor.name" loading="lazy"
                     class="h-10 w-auto max-w-40 object-contain opacity-80 grayscale transition group-hover:opacity-100 group-hover:grayscale-0" />
                <span v-else class="font-serif text-lg text-muted group-hover:text-ink">{{ sponsor.name }}</span>
            </a>
        </div>
    </section>

    <!-- "tiles": partner logos on white cards, full colour, with the tier underneath (site footer). -->
    <div v-else-if="sponsors.length && variant === 'tiles'" :aria-label="$t('Sponsors')">
        <p class="eyebrow mb-5 text-muted">{{ title || $t('Sponsors') }}</p>
        <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <li v-for="sponsor in sponsors" :key="sponsor.slug">
                <a :href="route('sponsors.go', [sponsor.slug, placement])" target="_blank" rel="noopener sponsored" :title="sponsor.name"
                   class="group flex h-full flex-col items-center justify-center gap-2 border border-line bg-white px-4 py-5 transition hover:-translate-y-0.5 hover:border-accent hover:shadow-md">
                    <img v-if="sponsor.logo" :src="sponsor.logo" :alt="sponsor.name" loading="lazy" class="h-10 w-full object-contain" />
                    <span v-else class="font-serif text-base text-ink">{{ sponsor.name }}</span>
                    <span v-if="sponsor.tier" class="text-[0.625rem] tracking-[0.16em] text-muted uppercase group-hover:text-accent">{{ sponsor.tier }}</span>
                </a>
            </li>
        </ul>
    </div>

    <div v-else-if="sponsors.length" :aria-label="$t('Sponsors')">
        <p class="eyebrow mb-3 text-muted">{{ title || $t('Sponsors') }}</p>
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            <a v-for="sponsor in sponsors" :key="sponsor.slug" :href="route('sponsors.go', [sponsor.slug, placement])"
               target="_blank" rel="noopener sponsored" :title="sponsor.name">
                <img v-if="sponsor.logo" :src="sponsor.logo" :alt="sponsor.name" loading="lazy" class="h-6 w-auto max-w-28 object-contain opacity-70 grayscale hover:opacity-100 hover:grayscale-0" />
                <span v-else class="text-sm text-muted hover:text-ink">{{ sponsor.name }}</span>
            </a>
        </div>
    </div>
</template>
