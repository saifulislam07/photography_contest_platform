<script setup>
import { Link } from '@inertiajs/vue3';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';

// One photograph of a People's Choice pool. Uncropped in a uniform frame, so every
// entry is seen as the photographer framed it and no format stands out in the grid.
defineProps({
    entry: { type: Object, required: true },
    voted: { type: Boolean, default: false },
    eager: { type: Boolean, default: false },
});
</script>

<template>
    <Link :href="entry.url" class="group block">
        <div class="relative flex aspect-[4/3] items-center justify-center overflow-hidden bg-[#f2f0eb] p-3 sm:p-4">
            <GalleryPhoto
                v-if="entry.photo"
                :photo="entry.photo"
                :eager="eager"
                sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw"
                img-class="max-h-full w-auto max-w-full object-contain shadow-sm transition duration-500 group-hover:scale-[1.02]"
            />
            <span v-if="entry.isSeries" class="absolute top-3 left-3 bg-white/90 px-2 py-1 text-[11px] font-medium tracking-[0.12em] uppercase">
                {{ $t('Series of :count', { count: entry.imageCount }) }}
            </span>
            <span v-if="voted" class="absolute top-3 right-3 flex items-center gap-1.5 bg-ink px-2.5 py-1 text-[11px] font-medium tracking-[0.12em] text-white uppercase">
                <svg class="size-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" /></svg>
                {{ $t('Your vote') }}
            </span>
        </div>
        <div class="mt-3 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="font-serif text-xl leading-snug group-hover:text-accent">{{ entry.title }}</p>
                <p class="text-sm text-muted">
                    <template v-if="entry.photographer">{{ entry.photographer.name }}<template v-if="entry.photographer.country"> · {{ entry.photographer.country }}</template></template>
                    <template v-else>{{ entry.category.name }}</template>
                </p>
            </div>
            <p v-if="entry.votes !== null && entry.votes !== undefined" class="shrink-0 text-right">
                <span class="block font-serif text-xl tabular-nums">{{ entry.votes.toLocaleString() }}</span>
                <span class="text-[11px] tracking-[0.12em] text-muted uppercase">{{ $t(entry.votes === 1 ? 'vote' : 'votes') }}</span>
            </p>
        </div>
    </Link>
</template>
