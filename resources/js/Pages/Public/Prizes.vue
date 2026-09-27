<script setup>
import { Link } from '@inertiajs/vue3';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PrizeList from '@/Components/Site/PrizeList.vue';
import SponsorStrip from '@/Components/Site/SponsorStrip.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    overallPrizes: { type: Array, required: true },
    categories: { type: Array, required: true },
});
</script>

<template>
    <PublicLayout>
        <PageHeader :title="$t('Prizes')" :lead="$t('Awards for the best single images and series in every category.')" />

        <div class="mx-auto max-w-5xl space-y-14 px-4 py-12 md:px-8">
            <p v-if="!overallPrizes.length && !categories.length" class="text-muted">{{ $t('Prizes will be announced soon.') }}</p>

            <section v-if="overallPrizes.length">
                <h2 class="font-serif text-3xl font-bold">{{ $t('Grand prizes') }}</h2>
                <PrizeList class="mt-4" :prizes="overallPrizes" />
            </section>

            <section v-for="category in categories" :key="category.slug">
                <h2 class="font-serif text-2xl font-bold">
                    <Link :href="route('categories.show', category.slug)" class="hover:text-accent">{{ category.name }}</Link>
                </h2>
                <PrizeList class="mt-4" :prizes="category.prizes" />
            </section>
        </div>

        <!-- Sponsor awards appear here from Phase 19. -->
        <SponsorStrip placement="prizes" />
    </PublicLayout>
</template>
