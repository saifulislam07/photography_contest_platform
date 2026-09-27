<script setup>
import { Link } from '@inertiajs/vue3';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

// "USD 10,000" → ["USD", "10,000"]: the currency is set small beside the amount.
const splitCash = (cash) => {
    const at = cash.indexOf(' ');
    return at > 0 ? [cash.slice(0, at), cash.slice(at + 1)] : ['', cash];
};

defineProps({
    overallPrizes: { type: Array, default: () => [] },
    categoryPrizes: { type: Array, default: () => [] },
});
</script>

<template>
    <section v-if="overallPrizes.length || categoryPrizes.length" class="border-y border-line bg-white py-20 md:py-32">
        <div class="container-page">
            <SectionHeading :title="$t('Prizes')" :eyebrow="$t('What you can win')" :link-href="route('prizes')" :link-label="$t('All prizes')" />

            <!-- Grand prizes: typographic, the amount is the hero. -->
            <ol v-if="overallPrizes.length" class="grid border-t border-ink md:grid-cols-3">
                <li
                    v-for="(prize, index) in overallPrizes"
                    :key="index"
                    class="border-b border-line py-8 md:border-b-0 md:px-8 md:py-10 md:first:pl-0"
                    :class="index > 0 ? 'md:border-l' : ''"
                >
                    <p class="eyebrow text-muted">{{ prize.title }}</p>
                    <p class="mt-4 font-serif leading-none font-medium tracking-tight whitespace-nowrap tabular-nums" :class="index === 0 ? 'text-accent' : ''">
                        <template v-if="prize.cash">
                            <span class="mr-2 inline-block align-top font-sans text-sm font-medium tracking-[0.14em] md:mt-1">{{ splitCash(prize.cash)[0] }}</span>
                            <span class="text-5xl lg:text-6xl">{{ splitCash(prize.cash)[1] }}</span>
                        </template>
                        <span v-else class="text-5xl">—</span>
                    </p>
                    <p class="mt-4 text-sm text-muted">{{ index === 0 ? $t('Plus the title, an exhibition and worldwide press.') : $t('Plus exhibition and publication.') }}</p>
                </li>
            </ol>

            <div v-if="categoryPrizes.length" class="mt-16 md:mt-20">
                <h3 class="eyebrow mb-6 text-muted">{{ $t('Category winners') }}</h3>
                <ul class="grid gap-x-12 md:grid-cols-2">
                    <li v-for="item in categoryPrizes" :key="item.slug" class="border-b border-line">
                        <Link :href="route('categories.show', item.slug)" class="group flex items-baseline justify-between gap-4 py-4">
                            <span class="font-serif text-xl group-hover:text-accent">{{ item.category }}</span>
                            <span class="shrink-0 text-sm text-muted tabular-nums">{{ item.prize.cash ?? item.prize.title }}</span>
                        </Link>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
