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

        <article :data-template="page.template">
            <header class="border-b border-line">
                <div class="container-page py-14 md:py-24">
                    <p class="eyebrow flex items-center gap-3 text-accent">
                        <span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ page.template === 'legal' ? $t('Legal') : $page.props.app.name }}
                    </p>
                    <h1 class="mt-4 max-w-4xl font-serif text-5xl leading-[1.05] font-medium tracking-tight md:text-7xl">{{ page.title }}</h1>
                    <p v-if="page.template === 'legal' && page.updatedAt" class="mt-5 text-sm text-muted">
                        {{ $t('Last updated :date', { date: new Date(page.updatedAt).toLocaleDateString() }) }}
                    </p>
                </div>
            </header>
            <!-- Body HTML is sanitized on save (App\Services\HtmlSanitizer). -->
            <div class="container-page max-w-3xl py-14 md:py-20">
                <div class="prose-content text-lg text-ink/85" v-html="page.body" />
            </div>
        </article>
    </PublicLayout>
</template>
