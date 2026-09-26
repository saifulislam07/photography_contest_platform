<script setup>
import { Link } from '@inertiajs/vue3';
import PrizeList from '@/Components/Site/PrizeList.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

defineProps({
    overallPrizes: { type: Array, default: () => [] },
    categoryPrizes: { type: Array, default: () => [] },
});
</script>

<template>
    <section v-if="overallPrizes.length || categoryPrizes.length" class="bg-white py-16 md:py-24">
        <div class="mx-auto max-w-7xl px-4 md:px-8">
            <SectionHeading :title="$t('Prizes')" :eyebrow="$t('What you can win')" :link-href="route('prizes')" :link-label="$t('All prizes')" />
            <div class="grid gap-10 lg:grid-cols-2">
                <div v-if="overallPrizes.length">
                    <h3 class="mb-2 font-semibold">{{ $t('Grand prizes') }}</h3>
                    <PrizeList :prizes="overallPrizes" :show-description="false" />
                </div>
                <div v-if="categoryPrizes.length">
                    <h3 class="mb-2 font-semibold">{{ $t('Category winners') }}</h3>
                    <ul class="divide-y divide-line">
                        <li v-for="item in categoryPrizes" :key="item.slug" class="flex flex-wrap justify-between gap-2 py-3">
                            <Link :href="route('categories.show', item.slug)" class="font-medium hover:text-accent">{{ item.category }}</Link>
                            <span class="text-muted">{{ item.prize.title }}<template v-if="item.prize.cash"> · {{ item.prize.cash }}</template></span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>
</template>
