<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import AwardBadge from '@/Components/Gallery/AwardBadge.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import JustifiedGrid from '@/Components/Gallery/JustifiedGrid.vue';
import Lightbox from '@/Components/Gallery/Lightbox.vue';
import EmailSignupForm from '@/Components/Site/EmailSignupForm.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    showcase: { type: Object, default: null }, // null: nothing published yet
    archive: { type: Array, default: () => [] },
});

// One lightbox over every photo on the page: overall awards, then each category.
const items = computed(() => {
    if (!props.showcase) return [];
    const entries = [...props.showcase.overall, ...props.showcase.categories.flatMap((category) => category.entries)];
    return entries.filter((entry) => entry.photo).map((entry) => ({ photo: entry.photo, title: entry.title, entry }));
});
const open = ref(null);
const openEntry = (entry) => (open.value = items.value.findIndex((item) => item.entry === entry));

const lead = computed(() => props.showcase?.overall[0] ?? null);

// The first categories render with the page; the rest right after the first paint, so the
// hero is not held up by dozens of grid images (mobile performance).
const allCategories = ref(false);
const visibleCategories = computed(() => (allCategories.value ? props.showcase?.categories ?? [] : (props.showcase?.categories ?? []).slice(0, 2)));
onMounted(() => {
    const later = window.requestIdleCallback ?? ((callback) => setTimeout(callback, 200));
    later(() => (allCategories.value = true));
});
const stats = computed(() => {
    const e = props.showcase?.edition;
    if (!e) return [];
    return [
        { value: e.winnersCount, label: 'Award winners' },
        { value: e.finalistsCount, label: 'In the gallery' },
        { value: e.categoriesCount, label: 'Categories' },
        { value: e.juryCount, label: 'Jury members' },
    ].filter((stat) => stat.value > 0);
});
</script>

<template>
    <PublicLayout>
        <template v-if="!showcase">
            <PageHeader :eyebrow="$page.props.edition?.name" :title="$t('The winners')" :lead="$t('The winning images will be showcased here once the jury’s results are announced.')" />
            <section class="container-page max-w-xl py-14 md:py-20">
                <p class="eyebrow mb-3 text-muted">{{ $t('Be the first to see them') }}</p>
                <EmailSignupForm list="notify" source="winners" button-label="Notify me" />
            </section>
        </template>

        <template v-else>
            <!-- Hero: the top award, full bleed -->
            <header class="relative isolate flex min-h-[78svh] items-end overflow-hidden bg-ink text-white">
                <GalleryPhoto v-if="showcase.cover" :photo="showcase.cover" sizes="100vw" eager img-class="absolute inset-0 -z-10 size-full object-cover" />
                <div class="absolute inset-0 -z-10 bg-linear-to-t from-black/80 via-black/25 to-black/5" aria-hidden="true"></div>
                <div class="container-page pt-28 pb-12 md:pb-16">
                    <p class="eyebrow text-white/80">{{ showcase.edition.name }}</p>
                    <h1 class="mt-3 font-serif text-5xl leading-[1.02] font-medium tracking-tight md:text-8xl">{{ $t('The winners') }}</h1>
                    <Link v-if="lead" :href="lead.url" class="mt-6 inline-block max-w-xl hover:opacity-90">
                        <AwardBadge :entry="lead" light class="-ml-2" />
                        <span class="mt-1 block font-serif text-2xl md:text-3xl">{{ lead.title }}</span>
                        <span class="block text-white/75">{{ lead.photographer ? lead.photographer.name : $t('Name not shown') }}<template v-if="lead.photographer?.country"> · {{ lead.photographer.country }}</template></span>
                    </Link>
                </div>
            </header>

            <!-- Numbers and other years -->
            <section class="border-b border-line">
                <div class="container-page flex flex-wrap items-center justify-between gap-6 py-6">
                    <dl class="flex flex-wrap gap-x-10 gap-y-3">
                        <div v-for="stat in stats" :key="stat.label">
                            <dt class="eyebrow text-muted">{{ $t(stat.label) }}</dt>
                            <dd class="font-serif text-3xl">{{ stat.value }}</dd>
                        </div>
                    </dl>
                    <nav v-if="archive.length > 1" :aria-label="$t('Other years')" class="flex flex-wrap items-center gap-2 text-sm">
                        <Link
                            v-for="year in archive"
                            :key="year.year"
                            :href="year.url"
                            class="border px-3 py-1.5"
                            :class="year.current ? 'border-ink bg-ink text-white' : 'border-line hover:border-ink'"
                            :aria-current="year.current ? 'page' : undefined"
                        >{{ year.year }}</Link>
                        <Link :href="route('winners.archive')" class="ml-1 text-muted underline-offset-4 hover:text-ink hover:underline">{{ $t('Archive') }}</Link>
                    </nav>
                </div>
            </section>

            <!-- Overall awards -->
            <section v-if="showcase.overall.length" class="container-page py-14 md:py-20">
                <SectionHeading :eyebrow="showcase.edition.name" :title="$t('Overall awards')" />
                <div class="grid gap-x-8 gap-y-14 md:grid-cols-2">
                    <article v-for="(entry, i) in showcase.overall" :key="entry.code" :class="i === 0 ? 'md:col-span-2' : ''">
                        <button type="button" class="block w-full overflow-hidden bg-line" :aria-label="$t('View :title larger', { title: entry.title })" @click="openEntry(entry)">
                            <GalleryPhoto v-if="entry.photo" :photo="entry.photo" :sizes="i === 0 ? '100vw' : '(min-width: 768px) 50vw, 100vw'"
                                :img-class="i === 0 ? 'aspect-[16/9] w-full object-cover' : 'aspect-[4/3] w-full object-cover'" />
                        </button>
                        <div class="mt-4 grid gap-4 md:grid-cols-[1fr_1.4fr]" :class="i === 0 ? '' : 'md:grid-cols-1'">
                            <div>
                                <AwardBadge :entry="entry" class="-ml-2" />
                                <h3 class="mt-1 font-serif text-3xl leading-tight">
                                    <Link :href="entry.url" class="hover:text-accent">{{ entry.title }}</Link>
                                </h3>
                                <p class="mt-1 text-muted">
                                    {{ entry.photographer ? entry.photographer.name : $t('Name not shown') }}<template v-if="entry.photographer?.country"> · {{ entry.photographer.country }}</template>
                                    · {{ entry.category.name }}
                                </p>
                            </div>
                            <blockquote v-if="entry.award?.citation" class="border-l-2 border-accent pl-4 font-serif text-lg leading-relaxed text-ink/80 italic">
                                “{{ entry.award.citation }}”
                            </blockquote>
                        </div>
                    </article>
                </div>
            </section>

            <!-- Categories -->
            <section v-for="category in visibleCategories" :key="category.slug" class="border-t border-line">
                <div class="container-page py-14 md:py-20">
                    <SectionHeading
                        :eyebrow="$t('Category')"
                        :title="category.name"
                        :link-href="category.count > category.entries.length ? category.url : ''"
                        :link-label="$t('All :count in :category', { count: category.count, category: category.name })"
                    />
                    <JustifiedGrid :entries="category.entries" @open="(i) => openEntry(category.entries[i])" />
                    <p v-if="category.count <= category.entries.length" class="mt-8">
                        <Link :href="category.url" class="eyebrow border-b border-ink pb-1 hover:border-accent hover:text-accent">{{ $t('Open :category', { category: category.name }) }} &rarr;</Link>
                    </p>
                </div>
            </section>

            <Lightbox v-model="open" :items="items" />
        </template>
    </PublicLayout>
</template>
