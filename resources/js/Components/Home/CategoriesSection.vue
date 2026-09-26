<script setup>
import CategoryCard from '@/Components/Site/CategoryCard.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

defineProps({ categories: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="categories.length" class="mx-auto max-w-7xl px-4 py-16 md:px-8 md:py-24">
        <SectionHeading :title="$t('Categories')" :eyebrow="$t('Enter in')" :link-href="route('categories.index')" :link-label="$t('All categories')" />
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            <CategoryCard v-for="category in categories" :key="category.slug" :category="category" />
        </div>
    </section>
</template>
