<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PrizeList from '@/Components/Site/PrizeList.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({ category: { type: Object, required: true } });

const megabytes = computed(() => Math.round(props.category.upload.maxFileBytes / 1024 / 1024));
const imagesLabel = computed(() => {
    const { minImages, maxImages } = props.category;
    return minImages === maxImages ? String(minImages) : `${minImages}–${maxImages}`;
});
</script>

<template>
    <PublicLayout>
        <header class="relative bg-ink text-white">
            <img
                v-if="category.cover"
                :src="category.cover.large"
                alt=""
                class="absolute inset-0 h-full w-full object-cover opacity-40"
                fetchpriority="high"
            />
            <div class="relative mx-auto max-w-7xl px-4 py-16 md:px-8 md:py-24">
                <Link :href="route('categories.index')" class="text-sm text-white/80 hover:text-white">&larr; {{ $t('All categories') }}</Link>
                <h1 class="mt-4 font-serif text-4xl font-bold md:text-6xl">{{ category.name }}</h1>
                <div class="mt-4 flex flex-wrap gap-2 text-sm">
                    <span class="rounded-full bg-white/15 px-3 py-1">{{ category.typeLabel }}</span>
                    <span v-if="category.isMonochrome" class="rounded-full bg-white/15 px-3 py-1">{{ $t('Monochrome') }}</span>
                    <span v-if="category.isYouth" class="rounded-full bg-white/15 px-3 py-1">{{ $t('Youth') }}</span>
                </div>
            </div>
        </header>

        <div class="mx-auto grid max-w-7xl gap-12 px-4 py-12 md:px-8 lg:grid-cols-3">
            <div class="space-y-10 lg:col-span-2">
                <div v-if="category.description" class="prose-content text-lg" v-html="category.description" />

                <section v-if="category.rules">
                    <h2 class="font-serif text-2xl font-bold">{{ $t('Category rules') }}</h2>
                    <div class="prose-content mt-4" v-html="category.rules" />
                </section>

                <section v-if="category.prizes.length">
                    <h2 class="font-serif text-2xl font-bold">{{ $t('Prizes') }}</h2>
                    <PrizeList class="mt-4" :prizes="category.prizes" />
                </section>
            </div>

            <aside class="h-fit rounded-xl border border-line bg-white p-6 lg:sticky lg:top-24">
                <h2 class="font-semibold">{{ $t('Entry requirements') }}</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">{{ category.type === 'series' ? $t('Images per series') : $t('Images per entry') }}</dt>
                        <dd class="font-medium">{{ imagesLabel }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">{{ $t('Entries per person') }}</dt>
                        <dd class="font-medium">{{ $t('up to :count', { count: category.maxEntriesPerUser }) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">{{ $t('File types') }}</dt>
                        <dd class="font-medium">{{ category.allowedTypes.join(', ') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">{{ $t('Long edge') }}</dt>
                        <dd class="font-medium">
                            {{ $t('at least :px px', { px: category.upload.minLongEdgePx }) }}
                            <template v-if="category.upload.maxLongEdgePx"> · {{ $t('at most :px px', { px: category.upload.maxLongEdgePx }) }}</template>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">{{ $t('Max file size') }}</dt>
                        <dd class="font-medium">{{ megabytes }} MB</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt class="text-muted">{{ $t('AI-assisted work') }}</dt>
                        <dd class="font-medium">{{ category.allowsAiAssisted ? $t('Allowed if declared') : $t('Not allowed') }}</dd>
                    </div>
                </dl>
                <Link
                    v-if="$page.props.edition?.acceptsSubmissions"
                    :href="$page.props.auth.user ? route('categories.index') : route('register')"
                    class="mt-6 block rounded-md bg-accent px-4 py-3 text-center font-semibold text-white hover:bg-accent-dark"
                >
                    {{ $t('Enter this category') }}
                </Link>
            </aside>
        </div>
    </PublicLayout>
</template>
