<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    post: { type: Object, required: true },
});
</script>

<template>
    <PublicLayout>
        <!-- Phase 6 designs this page. -->
        <article class="mx-auto max-w-3xl px-4 py-12 md:py-16">
            <Link :href="route('blog.index')" class="text-sm text-muted hover:text-ink">&larr; {{ $t('All news') }}</Link>
            <h1 class="mt-4 font-serif text-3xl font-bold md:text-4xl">{{ post.title }}</h1>
            <p class="mt-2 text-sm text-muted">
                {{ new Date(post.publishedAt).toLocaleDateString() }}
                <template v-if="post.author">· {{ post.author }}</template>
            </p>
            <img v-if="post.coverUrl" :src="post.coverUrl" alt="" class="mt-8 w-full rounded" />
            <!-- Body HTML is sanitized on save (App\Services\HtmlSanitizer). -->
            <div class="prose-content mt-8" v-html="post.body" />
        </article>
    </PublicLayout>
</template>
