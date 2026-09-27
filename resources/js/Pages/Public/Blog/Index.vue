<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDate } from '@/utils/dates';

const props = defineProps({
    posts: { type: Object, required: true },
});

// The newest post leads on the first page; the rest form a grid.
const isFirstPage = computed(() => !props.posts.prev_page_url);
const lead = computed(() => (isFirstPage.value ? props.posts.data[0] : null));
const rest = computed(() => (lead.value ? props.posts.data.slice(1) : props.posts.data));
</script>

<template>
    <PublicLayout>
        <PageHeader :eyebrow="$t('Journal')" :title="$t('News')" :lead="$t('Announcements, interviews and stories from the contest.')" />

        <div class="container-page py-14 md:py-20">
            <p v-if="!posts.data.length" class="text-muted">{{ $t('No news yet.') }}</p>

            <Link v-if="lead" :href="route('blog.show', lead.slug)" class="group mb-16 grid gap-8 border-b border-line pb-16 md:mb-20 md:pb-20 lg:grid-cols-12 lg:items-end">
                <div class="aspect-3/2 overflow-hidden bg-stone lg:col-span-7">
                    <img v-if="lead.coverUrl" :src="lead.coverUrl" alt="" class="size-full object-cover transition duration-700 group-hover:scale-[1.03]" />
                </div>
                <div class="lg:col-span-5">
                    <p class="eyebrow text-accent"><time :datetime="lead.publishedAt">{{ formatDate(lead.publishedAt) }}</time></p>
                    <h2 class="mt-3 font-serif text-3xl leading-tight font-medium group-hover:text-accent md:text-5xl">{{ lead.title }}</h2>
                    <p v-if="lead.excerpt" class="mt-4 text-lg text-muted">{{ lead.excerpt }}</p>
                    <span class="eyebrow mt-6 inline-flex items-center gap-2 border-b border-ink pb-1">{{ $t('Read more') }} <span aria-hidden="true">&rarr;</span></span>
                </div>
            </Link>

            <ul v-if="rest.length" class="grid gap-x-6 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="post in rest" :key="post.slug">
                    <Link :href="route('blog.show', post.slug)" class="group block">
                        <div class="aspect-3/2 overflow-hidden bg-stone">
                            <img v-if="post.coverUrl" :src="post.coverUrl" alt="" loading="lazy" class="size-full object-cover transition duration-700 group-hover:scale-[1.03]" />
                        </div>
                        <p class="eyebrow mt-5 text-muted"><time :datetime="post.publishedAt">{{ formatDate(post.publishedAt) }}</time></p>
                        <h2 class="mt-2 font-serif text-2xl leading-snug group-hover:text-accent">{{ post.title }}</h2>
                        <p v-if="post.excerpt" class="mt-3 line-clamp-3 text-muted">{{ post.excerpt }}</p>
                    </Link>
                </li>
            </ul>

            <nav v-if="posts.prev_page_url || posts.next_page_url" class="eyebrow mt-16 flex justify-between border-t border-ink pt-6">
                <Link v-if="posts.prev_page_url" :href="posts.prev_page_url" class="hover:text-accent">&larr; {{ $t('Newer') }}</Link>
                <span v-else />
                <Link v-if="posts.next_page_url" :href="posts.next_page_url" class="hover:text-accent">{{ $t('Older') }} &rarr;</Link>
            </nav>
        </div>
    </PublicLayout>
</template>
