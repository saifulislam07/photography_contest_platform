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
        <PageHeader :eyebrow="$page.props.edition?.name" :title="$t('Prizes')" :lead="$t('Awards for the best single images and series in every category.')" />

        <div class="container-page py-14 md:py-20">
            <p v-if="!overallPrizes.length && !categories.length" class="text-muted">{{ $t('Prizes will be announced soon.') }}</p>

            <section v-if="overallPrizes.length" class="grid gap-8 lg:grid-cols-12">
                <h2 class="font-serif text-3xl font-medium lg:col-span-4">{{ $t('Grand prizes') }}</h2>
                <PrizeList class="lg:col-span-8" :prizes="overallPrizes" />
            </section>

            <section v-for="category in categories" :key="category.slug" class="mt-16 grid gap-8 md:mt-20 lg:grid-cols-12">
                <div class="lg:col-span-4">
                    <Link :href="route('categories.show', category.slug)" class="group block">
                        <div v-if="category.cover" class="mb-4 hidden aspect-3/2 overflow-hidden bg-stone lg:block">
                            <img :src="category.cover.src" alt="" loading="lazy" class="size-full object-cover transition duration-700 group-hover:scale-[1.04]" />
                        </div>
                        <h2 class="font-serif text-3xl font-medium group-hover:text-accent">{{ category.name }}</h2>
                    </Link>
                </div>
                <PrizeList class="lg:col-span-8" :prizes="category.prizes" />
            </section>
        </div>

        <!-- Sponsor awards appear here from Phase 19. -->
        <SponsorStrip placement="prizes" />
    </PublicLayout>
</template>
