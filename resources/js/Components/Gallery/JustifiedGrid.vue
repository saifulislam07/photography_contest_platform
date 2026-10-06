<script setup>
import { Link } from '@inertiajs/vue3';
import AwardBadge from '@/Components/Gallery/AwardBadge.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';

// Justified rows in pure CSS: every item grows in proportion to its aspect ratio, so rows
// fill the width without cropping and without any layout script (fast, no layout shift).
// Clicking a photo opens the lightbox (emits `open`); the caption links to the entry page.
const props = defineProps({
    entries: { type: Array, required: true },
    rowHeight: { type: Number, default: 300 },
    // Images above the fold: loaded at once (the first one is usually the page's largest paint).
    eagerCount: { type: Number, default: 0 },
});

defineEmits(['open']);

const ratio = (entry) => (entry.photo ? entry.photo.width / entry.photo.height : 1.5);
const itemStyle = (entry) => ({
    flexGrow: ratio(entry) * 100,
    flexBasis: `${Math.round(ratio(entry) * props.rowHeight * 0.75)}px`,
});
</script>

<template>
    <ul class="justified-grid flex flex-wrap gap-2 md:gap-3" role="list">
        <li v-for="(entry, index) in entries" :key="entry.code" class="group relative" :style="itemStyle(entry)">
            <button
                type="button"
                class="relative block w-full overflow-hidden bg-line focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                :aria-label="$t('View :title larger', { title: entry.title })"
                @click="$emit('open', index)"
            >
                <i class="block" :style="{ paddingBottom: `${100 / ratio(entry)}%` }" aria-hidden="true"></i>
                <GalleryPhoto
                    v-if="entry.photo"
                    :photo="entry.photo"
                    :eager="index < eagerCount"
                    sizes="(min-width: 1024px) 40vw, (min-width: 640px) 60vw, 100vw"
                    img-class="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-[1.02]"
                />
                <span v-if="entry.isSeries" class="absolute top-2 right-2 bg-ink/80 px-2 py-0.5 text-[11px] font-medium text-white">
                    {{ $t(':count images', { count: entry.imageCount }) }}
                </span>
            </button>
            <Link :href="entry.url" class="mt-2 block pr-2 hover:text-accent">
                <AwardBadge :entry="entry" class="-ml-2" />
                <span class="mt-1 block font-serif text-lg leading-snug">{{ entry.title }}</span>
                <span class="block text-sm text-muted">
                    {{ entry.photographer ? entry.photographer.name : $t('Name not shown') }}<template v-if="entry.photographer?.country"> · {{ entry.photographer.country }}</template>
                </span>
            </Link>
        </li>
    </ul>
</template>

<style scoped>
/* Keep the last row from stretching a single image across the page. */
.justified-grid::after {
    content: '';
    flex-grow: 1000000;
}
</style>
