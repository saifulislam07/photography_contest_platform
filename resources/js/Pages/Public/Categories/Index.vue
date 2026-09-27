<script setup>
import CategoryCard from '@/Components/Site/CategoryCard.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({ categories: { type: Array, required: true } });
</script>

<template>
    <PublicLayout>
        <PageHeader :title="$t('Categories')" :lead="$t('Choose where your work belongs. Each category has its own rules and prizes.')" />

        <section class="mx-auto max-w-7xl px-4 py-12 md:px-8">
            <p v-if="!categories.length" class="text-muted">{{ $t('Categories will be announced soon.') }}</p>
            <div v-else class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <CategoryCard v-for="category in categories" :key="category.slug" :category="category" />
            </div>
        </section>
    </PublicLayout>
</template>
