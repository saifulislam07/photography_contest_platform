<script setup>
import CategoryCard from '@/Components/Site/CategoryCard.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

defineProps({ categories: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="categories.length" class="container-page py-20 md:py-32">
        <SectionHeading
            :title="$t('Categories')"
            :eyebrow="$t('Enter in')"
            :lead="$t('Single images and series, colour and monochrome. Enter as many categories as you like.')"
            :link-href="route('categories.index')"
            :link-label="$t('All categories')"
        />
        <div class="grid grid-cols-2 gap-2 sm:gap-3 md:grid-cols-3 lg:grid-cols-5">
            <CategoryCard v-for="(category, index) in categories" :key="category.slug" :category="category" :index="index" />
        </div>
    </section>
</template>
