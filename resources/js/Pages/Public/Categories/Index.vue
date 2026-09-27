<script setup>
import CategoryCard from '@/Components/Site/CategoryCard.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({ categories: { type: Array, required: true } });
</script>

<template>
    <PublicLayout>
        <PageHeader
            :eyebrow="$page.props.edition?.name"
            :title="$t('Categories')"
            :lead="$t('Choose where your work belongs. Each category has its own rules and prizes.')"
        />

        <section class="container-page py-14 md:py-20">
            <p v-if="!categories.length" class="text-muted">{{ $t('Categories will be announced soon.') }}</p>
            <div v-else class="grid gap-x-3 gap-y-10 sm:grid-cols-2 lg:grid-cols-3">
                <article v-for="(category, index) in categories" :key="category.slug">
                    <CategoryCard :category="category" :index="index" aspect="aspect-4/3" large />
                    <p v-if="category.description" class="mt-4 line-clamp-2 text-sm text-muted">{{ category.description.replace(/<[^>]*>/g, ' ') }}</p>
                </article>
            </div>
        </section>
    </PublicLayout>
</template>
