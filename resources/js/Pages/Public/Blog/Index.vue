<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    posts: { type: Object, required: true },
});

const formatDate = (iso) => (iso ? new Date(iso).toLocaleDateString() : '');
</script>

<template>
    <PublicLayout>
        <!-- Phase 6 designs this page. -->
        <div class="mx-auto max-w-4xl px-4 py-12 md:py-16">
            <h1 class="font-serif text-3xl font-bold md:text-4xl">{{ $t('News') }}</h1>

            <p v-if="!posts.data.length" class="mt-8 text-muted">{{ $t('No news yet.') }}</p>

            <ul v-else class="mt-8 space-y-8">
                <li v-for="post in posts.data" :key="post.slug" class="flex flex-col gap-4 sm:flex-row">
                    <img v-if="post.coverUrl" :src="post.coverUrl" alt="" loading="lazy" class="aspect-video w-full rounded object-cover sm:w-56" />
                    <div>
                        <p class="text-sm text-muted">{{ formatDate(post.publishedAt) }}</p>
                        <h2 class="mt-1 text-xl font-semibold">
                            <Link :href="route('blog.show', post.slug)" class="hover:text-accent">{{ post.title }}</Link>
                        </h2>
                        <p v-if="post.excerpt" class="mt-2 text-muted">{{ post.excerpt }}</p>
                    </div>
                </li>
            </ul>

            <nav v-if="posts.prev_page_url || posts.next_page_url" class="mt-10 flex justify-between text-sm">
                <Link v-if="posts.prev_page_url" :href="posts.prev_page_url" class="hover:text-accent">&larr; {{ $t('Newer') }}</Link>
                <span v-else />
                <Link v-if="posts.next_page_url" :href="posts.next_page_url" class="hover:text-accent">{{ $t('Older') }} &rarr;</Link>
            </nav>
        </div>
    </PublicLayout>
</template>
