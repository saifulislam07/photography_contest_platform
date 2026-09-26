<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    page: { type: Object, required: true },
    preview: { type: Boolean, default: false },
});
</script>

<template>
    <PublicLayout>
        <div v-if="preview" class="bg-amber-100 px-4 py-2 text-center text-sm text-amber-900" role="status">
            {{ $t('Preview — this page is not published yet. Only staff can see it.') }}
        </div>

        <!-- Phase 6 styles each template (default, legal, landing). -->
        <article class="mx-auto max-w-3xl px-4 py-12 md:py-16" :data-template="page.template">
            <h1 class="font-serif text-3xl font-bold md:text-4xl">{{ page.title }}</h1>
            <p v-if="page.template === 'legal' && page.updatedAt" class="mt-2 text-sm text-muted">
                {{ $t('Last updated :date', { date: new Date(page.updatedAt).toLocaleDateString() }) }}
            </p>
            <!-- Body HTML is sanitized on save (App\Services\HtmlSanitizer). -->
            <div class="prose-content mt-8" v-html="page.body" />
        </article>
    </PublicLayout>
</template>
