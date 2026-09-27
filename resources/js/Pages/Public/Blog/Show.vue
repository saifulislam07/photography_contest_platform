<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDate } from '@/utils/dates';

defineProps({
    post: { type: Object, required: true },
});
</script>

<template>
    <PublicLayout>
        <article class="pb-20 md:pb-28">
            <header class="container-page max-w-4xl pt-14 text-center md:pt-24">
                <Link :href="route('blog.index')" class="eyebrow text-muted hover:text-ink">&larr; {{ $t('All news') }}</Link>
                <h1 class="mt-6 font-serif text-4xl leading-[1.08] font-medium tracking-tight md:text-6xl">{{ post.title }}</h1>
                <p class="eyebrow mt-6 text-muted">
                    <time :datetime="post.publishedAt">{{ formatDate(post.publishedAt) }}</time>
                    <template v-if="post.author"> · {{ post.author }}</template>
                </p>
            </header>
            <figure v-if="post.coverUrl" class="container-page mt-12 max-w-6xl md:mt-16">
                <img :src="post.coverUrl" alt="" class="aspect-video w-full object-cover" />
            </figure>
            <!-- Body HTML is sanitized on save (App\Services\HtmlSanitizer). -->
            <div class="container-page mt-12 max-w-3xl md:mt-16">
                <div class="prose-content text-lg text-ink/85" v-html="post.body" />
            </div>
        </article>
    </PublicLayout>
</template>
