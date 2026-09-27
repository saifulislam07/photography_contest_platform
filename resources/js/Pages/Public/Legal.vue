<script setup>
import { Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDate } from '@/utils/dates';

defineProps({
    title: { type: String, required: true },
    body: { type: String, default: '' },
    version: { type: String, default: null },
    publishedAt: { type: String, default: null },
    isCurrent: { type: Boolean, default: true },
    currentUrl: { type: String, required: true },
    history: { type: Array, default: () => [] },
});
</script>

<template>
    <PublicLayout>
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 md:px-8 lg:grid-cols-4">
            <article class="lg:col-span-3">
                <div v-if="!isCurrent" class="mb-6 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    {{ $t('You are reading an older version.') }}
                    <Link :href="currentUrl" class="font-medium underline">{{ $t('Read the current version') }}</Link>
                </div>
                <h1 class="font-serif text-4xl font-bold">{{ title }}</h1>
                <p class="mt-2 text-sm text-muted">
                    <template v-if="version">{{ $t('Version :v', { v: version }) }} · </template>
                    <template v-if="publishedAt">{{ version ? $t('Effective :date', { date: formatDate(publishedAt) }) : $t('Last updated :date', { date: formatDate(publishedAt) }) }}</template>
                </p>
                <!-- Sanitized on save (App\Services\HtmlSanitizer). -->
                <div class="prose-content mt-8" v-html="body" />
            </article>

            <aside v-if="history.length > 1" class="h-fit rounded-xl border border-line bg-white p-5 text-sm lg:sticky lg:top-24">
                <h2 class="font-semibold">{{ $t('Version history') }}</h2>
                <ol class="mt-3 space-y-3">
                    <li v-for="item in history" :key="item.version">
                        <Link :href="item.url" class="font-medium hover:text-accent" :class="item.version === version ? 'text-accent' : ''">
                            {{ $t('Version :v', { v: item.version }) }}
                        </Link>
                        <span v-if="item.current" class="ml-1 text-xs text-muted">({{ $t('current') }})</span>
                        <p class="text-xs text-muted">{{ formatDate(item.publishedAt) }}</p>
                        <p v-if="item.summary" class="mt-1 text-xs text-muted">{{ item.summary }}</p>
                    </li>
                </ol>
            </aside>
        </div>
    </PublicLayout>
</template>
