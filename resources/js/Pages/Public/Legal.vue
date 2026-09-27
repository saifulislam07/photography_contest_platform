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
        <div class="container-page grid gap-14 py-14 md:py-24 lg:grid-cols-12">
            <article class="lg:col-span-8">
                <div v-if="!isCurrent" class="mb-8 border-l-2 border-amber-600 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">
                    {{ $t('You are reading an older version.') }}
                    <Link :href="currentUrl" class="font-medium underline">{{ $t('Read the current version') }}</Link>
                </div>
                <p class="eyebrow text-accent">{{ $t('Legal') }}</p>
                <h1 class="mt-3 font-serif text-5xl leading-[1.05] font-medium tracking-tight md:text-6xl">{{ title }}</h1>
                <p class="mt-4 text-sm text-muted">
                    <template v-if="version">{{ $t('Version :v', { v: version }) }} · </template>
                    <template v-if="publishedAt">{{ version ? $t('Effective :date', { date: formatDate(publishedAt) }) : $t('Last updated :date', { date: formatDate(publishedAt) }) }}</template>
                </p>
                <!-- Sanitized on save (App\Services\HtmlSanitizer). -->
                <div class="prose-content mt-10 border-t border-ink pt-8 text-ink/85" v-html="body" />
            </article>

            <aside v-if="history.length > 1" class="h-fit border-t border-ink pt-5 text-sm lg:sticky lg:top-28 lg:col-span-3 lg:col-start-10">
                <h2 class="eyebrow text-muted">{{ $t('Version history') }}</h2>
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
