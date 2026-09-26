<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// SPONSORS SLOT (Phase 19): renders sponsors for a placement when the shared
// `sponsors` prop has any; renders nothing until then.
const props = defineProps({ placement: { type: String, default: 'home_strip' } });

const sponsors = computed(() => (usePage().props.sponsors ?? []).filter((sponsor) => (sponsor.placements ?? []).includes(props.placement)));
</script>

<template>
    <section v-if="sponsors.length" class="border-t border-line bg-white py-10" :aria-label="$t('Sponsors')">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-center gap-10 px-4 md:px-8">
            <a v-for="sponsor in sponsors" :key="sponsor.slug" :href="sponsor.url" target="_blank" rel="noopener sponsored">
                <img :src="sponsor.logo" :alt="sponsor.name" loading="lazy" class="h-10 w-auto opacity-80 grayscale hover:opacity-100 hover:grayscale-0" />
            </a>
        </div>
    </section>
</template>
