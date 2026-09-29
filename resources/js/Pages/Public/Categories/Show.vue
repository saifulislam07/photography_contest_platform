<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PrizeList from '@/Components/Site/PrizeList.vue';
import SponsorStrip from '@/Components/Site/SponsorStrip.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({ category: { type: Object, required: true } });

const megabytes = computed(() => Math.round(props.category.upload.maxFileBytes / 1024 / 1024));
const imagesLabel = computed(() => {
    const { minImages, maxImages } = props.category;
    return minImages === maxImages ? String(minImages) : `${minImages}–${maxImages}`;
});
const tags = computed(() => [props.category.typeLabel, props.category.isMonochrome && 'Monochrome', props.category.isYouth && 'Youth'].filter(Boolean));
</script>

<template>
    <PublicLayout>
        <header class="relative isolate flex min-h-96 items-end overflow-hidden bg-ink text-white md:min-h-144">
            <img
                v-if="category.cover"
                :src="category.cover.large"
                alt=""
                class="absolute inset-0 -z-10 size-full object-cover"
                fetchpriority="high"
            />
            <div class="absolute inset-0 -z-10 bg-linear-to-t from-black/80 via-black/25 to-black/10" aria-hidden="true"></div>
            <div class="container-page pt-24 pb-10 md:pb-16">
                <Link :href="route('categories.index')" class="eyebrow text-white/80 hover:text-white">&larr; {{ $t('All categories') }}</Link>
                <h1 class="mt-5 font-serif text-5xl leading-[1.02] font-medium tracking-tight md:text-8xl">{{ category.name }}</h1>
                <p class="eyebrow mt-6 flex flex-wrap gap-x-5 gap-y-2 text-white/85">
                    <span v-for="tag in tags" :key="tag">{{ $t(tag) }}</span>
                </p>
            </div>
        </header>

        <div class="container-page grid gap-14 py-14 md:py-20 lg:grid-cols-12">
            <div class="space-y-16 lg:col-span-7">
                <div v-if="category.description" class="prose-content font-serif text-xl leading-relaxed md:text-2xl" v-html="category.description" />

                <section v-if="category.rules">
                    <h2 class="eyebrow mb-5 text-accent">{{ $t('Category rules') }}</h2>
                    <div class="prose-content border-t border-ink pt-6 text-ink/80" v-html="category.rules" />
                </section>

                <section v-if="category.prizes.length">
                    <h2 class="eyebrow mb-5 text-accent">{{ $t('Prizes') }}</h2>
                    <PrizeList :prizes="category.prizes" />
                </section>
            </div>

            <aside class="h-fit border-t border-ink lg:sticky lg:top-28 lg:col-span-4 lg:col-start-9">
                <h2 class="eyebrow py-5 text-muted">{{ $t('Entry requirements') }}</h2>
                <dl class="text-sm">
                    <div class="flex justify-between gap-4 border-b border-line py-3">
                        <dt class="text-muted">{{ category.type === 'series' ? $t('Images per series') : $t('Images per entry') }}</dt>
                        <dd class="text-right font-medium">{{ imagesLabel }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-line py-3">
                        <dt class="text-muted">{{ $t('Entries per person') }}</dt>
                        <dd class="text-right font-medium">{{ $t('up to :count', { count: category.maxEntriesPerUser }) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-line py-3">
                        <dt class="text-muted">{{ $t('File types') }}</dt>
                        <dd class="text-right font-medium uppercase">{{ category.allowedTypes.join(', ') }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-line py-3">
                        <dt class="text-muted">{{ $t('Long edge') }}</dt>
                        <dd class="text-right font-medium">
                            {{ $t('at least :px px', { px: category.upload.minLongEdgePx }) }}
                            <template v-if="category.upload.maxLongEdgePx"><br />{{ $t('at most :px px', { px: category.upload.maxLongEdgePx }) }}</template>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-line py-3">
                        <dt class="text-muted">{{ $t('Max file size') }}</dt>
                        <dd class="text-right font-medium">{{ megabytes }} MB</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-line py-3">
                        <dt class="text-muted">{{ $t('AI-assisted work') }}</dt>
                        <dd class="text-right font-medium">{{ category.allowsAiAssisted ? $t('Allowed if declared') : $t('Not allowed') }}</dd>
                    </div>
                </dl>
                <Link
                    v-if="$page.props.edition?.acceptsSubmissions"
                    :href="$page.props.auth.user ? route('categories.index') : route('register')"
                    class="btn mt-8 w-full bg-ink text-white hover:bg-accent"
                >
                    {{ $t('Enter this category') }} <span aria-hidden="true">&rarr;</span>
                </Link>
            </aside>
        </div>
        <SponsorStrip placement="category_page" />
    </PublicLayout>
</template>
