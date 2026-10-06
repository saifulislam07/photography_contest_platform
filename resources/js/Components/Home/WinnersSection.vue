<script setup>
import { Link } from '@inertiajs/vue3';
import AwardBadge from '@/Components/Gallery/AwardBadge.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';

// Home page: the award winners of the latest published edition (Phase 21), or a note
// while the current results are still embargoed.
defineProps({ winners: { type: Object, default: null } });
</script>

<template>
    <section id="winners" class="scroll-mt-20 border-b border-line">
        <div v-if="winners" class="container-page py-20 md:py-28">
            <SectionHeading
                :eyebrow="winners.edition.name"
                :title="$t('The :year winners', { year: winners.edition.year })"
                :link-href="winners.edition.url"
                :link-label="$t('See all winners')"
            />
            <ul class="grid gap-x-6 gap-y-12 sm:grid-cols-2 lg:grid-cols-3" role="list">
                <li v-for="entry in winners.entries" :key="entry.code">
                    <Link :href="entry.url" class="group block">
                        <div class="overflow-hidden bg-line">
                            <GalleryPhoto v-if="entry.photo" :photo="entry.photo" img-class="aspect-[4/3] w-full object-cover transition duration-500 group-hover:scale-[1.02]" />
                        </div>
                        <AwardBadge :entry="entry" class="mt-3 -ml-2" />
                        <p class="mt-1 font-serif text-xl leading-snug group-hover:text-accent">{{ entry.title }}</p>
                        <p class="text-sm text-muted">{{ entry.photographer ? entry.photographer.name : $t('Name not shown') }}<template v-if="entry.photographer?.country"> · {{ entry.photographer.country }}</template></p>
                    </Link>
                </li>
            </ul>
        </div>

        <div v-else class="container-page py-24 md:py-40">
            <p class="eyebrow flex items-center gap-3 text-accent"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $page.props.edition?.name }}</p>
            <h2 class="mt-5 font-serif text-5xl leading-[1.02] font-medium tracking-tight md:text-8xl">{{ $t('The winners') }}</h2>
            <p class="mt-8 max-w-2xl text-lg text-muted md:text-xl">
                {{ $t('The winning images will be showcased here. Thank you to every photographer who took part.') }}
            </p>
        </div>
    </section>
</template>
