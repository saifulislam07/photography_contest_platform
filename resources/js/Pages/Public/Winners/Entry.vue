<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AwardBadge from '@/Components/Gallery/AwardBadge.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import Lightbox from '@/Components/Gallery/Lightbox.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    edition: { type: Object, required: true },
    entry: { type: Object, required: true },
    previous: { type: Object, default: null },
    next: { type: Object, default: null },
});

const items = computed(() => props.entry.images.map((image, i) => ({
    photo: image.photo,
    title: image.title || (props.entry.isSeries ? `${props.entry.title} — ${i + 1}/${props.entry.images.length}` : props.entry.title),
    caption: [image.caption, image.location, image.year].filter(Boolean).join(' · '),
})));
const open = ref(null);

const shareUrl = typeof window !== 'undefined' ? window.location.href : '';
const share = computed(() => {
    const url = encodeURIComponent(shareUrl);
    const text = encodeURIComponent(`${props.entry.title} — ${props.entry.award?.title ?? props.entry.stageLabel}`);
    return [
        { label: 'Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${url}` },
        { label: 'X', href: `https://twitter.com/intent/tweet?url=${url}&text=${text}` },
        { label: 'LinkedIn', href: `https://www.linkedin.com/sharing/share-offsite/?url=${url}` },
    ];
});
</script>

<template>
    <PublicLayout>
        <article>
            <!-- The photograph(s) -->
            <div class="bg-[#f2f0eb]">
                <div class="container-page py-6 md:py-10">
                    <p class="text-sm">
                        <Link :href="edition.url" class="text-muted hover:text-ink">{{ $t('Winners :year', { year: edition.year }) }}</Link>
                        <span class="mx-2 text-muted" aria-hidden="true">/</span>
                        <Link :href="route('winners.category', [edition.year, entry.category.slug])" class="text-muted hover:text-ink">{{ entry.category.name }}</Link>
                    </p>

                    <div v-if="!entry.isSeries" class="mt-5 flex justify-center">
                        <button type="button" class="block" :aria-label="$t('View :title larger', { title: entry.title })" @click="open = 0">
                            <GalleryPhoto :photo="entry.images[0].photo" sizes="(min-width: 1280px) 1200px, 100vw" eager img-class="max-h-[78svh] w-auto object-contain" />
                        </button>
                    </div>

                    <ol v-else class="mt-5 space-y-10 md:space-y-16">
                        <li v-for="(image, i) in entry.images" :key="image.photo.src">
                            <figure>
                                <button type="button" class="mx-auto block" :aria-label="$t('View image :n larger', { n: i + 1 })" @click="open = i">
                                    <GalleryPhoto :photo="image.photo" sizes="(min-width: 1280px) 1100px, 100vw" :eager="i === 0" img-class="mx-auto max-h-[78svh] w-auto object-contain" />
                                </button>
                                <figcaption class="mx-auto mt-3 max-w-3xl text-sm text-muted">
                                    <span class="font-medium text-ink tabular-nums">{{ i + 1 }}/{{ entry.images.length }}</span>
                                    <template v-if="image.title"> · {{ image.title }}</template>
                                    <template v-if="image.caption"> — {{ image.caption }}</template>
                                </figcaption>
                            </figure>
                        </li>
                    </ol>
                </div>
            </div>

            <!-- About the work -->
            <div class="container-page grid gap-12 py-12 md:grid-cols-12 md:py-16">
                <div class="md:col-span-7">
                    <AwardBadge :entry="entry" class="-ml-2" />
                    <h1 class="mt-2 font-serif text-4xl leading-tight font-medium tracking-tight md:text-6xl">{{ entry.title }}</h1>
                    <p class="mt-3 text-lg text-muted">{{ entry.category.name }} · {{ edition.name }}</p>

                    <div v-for="award in entry.awards" :key="award.title" class="mt-10">
                        <p class="eyebrow text-accent">{{ award.title }}</p>
                        <blockquote v-if="award.citation" class="mt-3 border-l-2 border-accent pl-5 font-serif text-2xl leading-relaxed text-ink/85 italic">
                            “{{ award.citation }}”
                        </blockquote>
                        <p v-if="award.citation" class="mt-2 pl-5 text-sm text-muted">{{ $t('The jury') }}</p>
                    </div>

                    <section v-if="entry.statement" class="mt-12">
                        <h2 class="eyebrow text-muted">{{ entry.isSeries ? $t('About the series') : $t('About the image') }}</h2>
                        <p class="mt-3 text-lg leading-relaxed whitespace-pre-line">{{ entry.statement }}</p>
                    </section>

                    <dl v-if="!entry.isSeries && (entry.images[0].location || entry.images[0].year || entry.images[0].caption)" class="mt-10 grid gap-4 text-sm sm:grid-cols-3">
                        <div v-if="entry.images[0].caption" class="sm:col-span-3"><dt class="eyebrow text-muted">{{ $t('Caption') }}</dt><dd class="mt-1">{{ entry.images[0].caption }}</dd></div>
                        <div v-if="entry.images[0].location"><dt class="eyebrow text-muted">{{ $t('Location') }}</dt><dd class="mt-1">{{ entry.images[0].location }}</dd></div>
                        <div v-if="entry.images[0].year"><dt class="eyebrow text-muted">{{ $t('Year') }}</dt><dd class="mt-1">{{ entry.images[0].year }}</dd></div>
                    </dl>
                </div>

                <aside class="space-y-10 md:col-span-4 md:col-start-9">
                    <section>
                        <h2 class="eyebrow text-muted">{{ $t('Photographer') }}</h2>
                        <template v-if="entry.photographer">
                            <p class="mt-2 font-serif text-2xl">{{ entry.photographer.name }}</p>
                            <p v-if="entry.photographer.country" class="text-muted">{{ entry.photographer.country }}</p>
                            <p v-if="entry.photographer.bio" class="mt-3 leading-relaxed">{{ entry.photographer.bio }}</p>
                        </template>
                        <p v-else class="mt-2 text-muted">{{ $t('The photographer has chosen not to be named publicly.') }}</p>
                    </section>

                    <section>
                        <h2 class="eyebrow text-muted">{{ $t('Share') }}</h2>
                        <ul class="mt-2 flex flex-wrap gap-4 text-sm">
                            <li v-for="item in share" :key="item.label">
                                <a :href="item.href" target="_blank" rel="noopener noreferrer" class="border-b border-ink pb-0.5 hover:border-accent hover:text-accent">{{ item.label }}</a>
                            </li>
                        </ul>
                    </section>
                </aside>
            </div>

            <!-- Previous / next in the category -->
            <nav v-if="previous || next" class="border-t border-line" :aria-label="$t('More from :category', { category: entry.category.name })">
                <div class="container-page grid grid-cols-2 gap-6 py-8">
                    <Link v-if="previous" :href="previous.url" class="group flex items-center gap-4">
                        <span class="hidden size-16 shrink-0 overflow-hidden bg-line sm:block"><GalleryPhoto v-if="previous.photo" :photo="previous.photo" sizes="64px" /></span>
                        <span class="min-w-0"><span class="eyebrow text-muted">&larr; {{ $t('Previous') }}</span><span class="block truncate font-serif text-lg group-hover:text-accent">{{ previous.title }}</span></span>
                    </Link>
                    <span v-else></span>
                    <Link v-if="next" :href="next.url" class="group flex items-center justify-end gap-4 text-right">
                        <span class="min-w-0"><span class="eyebrow text-muted">{{ $t('Next') }} &rarr;</span><span class="block truncate font-serif text-lg group-hover:text-accent">{{ next.title }}</span></span>
                        <span class="hidden size-16 shrink-0 overflow-hidden bg-line sm:block"><GalleryPhoto v-if="next.photo" :photo="next.photo" sizes="64px" /></span>
                    </Link>
                </div>
            </nav>
        </article>

        <Lightbox v-model="open" :items="items" />
    </PublicLayout>
</template>
