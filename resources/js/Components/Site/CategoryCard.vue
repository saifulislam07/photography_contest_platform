<script setup>
import { Link } from '@inertiajs/vue3';

// Image-led category tile: the cover fills the card, the title sits on a soft gradient.
defineProps({
    category: { type: Object, required: true },
    index: { type: Number, default: null },
    aspect: { type: String, default: 'aspect-4/5' },
    large: { type: Boolean, default: false },
});
</script>

<template>
    <Link
        :href="route('categories.show', category.slug)"
        class="group relative isolate block overflow-hidden bg-stone focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
        :class="aspect"
    >
        <img
            v-if="category.cover"
            :src="large ? category.cover.large : category.cover.src"
            :alt="category.name"
            loading="lazy"
            decoding="async"
            class="absolute inset-0 -z-10 size-full object-cover transition duration-700 ease-out group-hover:scale-[1.04]"
        />
        <div v-else class="absolute inset-0 -z-10 bg-linear-to-br from-stone to-line" aria-hidden="true"></div>
        <div
            class="absolute inset-0 -z-10 bg-linear-to-t to-transparent transition-opacity group-hover:opacity-90"
            :class="category.cover ? 'from-black/75 via-black/15' : 'from-black/5'"
            aria-hidden="true"
        ></div>

        <div class="flex h-full flex-col justify-between p-4 sm:p-5 md:p-6" :class="category.cover ? 'text-white' : 'text-ink'">
            <div class="flex items-start justify-between gap-2">
                <span v-if="index !== null" class="font-serif text-sm tabular-nums opacity-80">{{ String(index + 1).padStart(2, '0') }}</span>
                <span class="eyebrow flex flex-wrap justify-end gap-x-3 gap-y-1 opacity-90">
                    <span v-if="category.type !== 'single'">{{ category.typeLabel }}</span>
                    <span v-if="category.isMonochrome">{{ $t('Monochrome') }}</span>
                    <span v-if="category.isYouth">{{ $t('Youth') }}</span>
                </span>
            </div>
            <div>
                <h3 class="font-serif leading-tight font-medium" :class="large ? 'text-3xl md:text-4xl' : 'text-xl sm:text-2xl'">{{ category.name }}</h3>
                <p v-if="category.prizes.length && category.prizes[0].cash" class="mt-2 text-sm opacity-85" :class="large ? '' : 'hidden sm:block'">
                    {{ $t('First prize') }} · {{ category.prizes[0].cash }}
                </p>
                <span class="eyebrow mt-4 inline-flex items-center gap-2 border-b border-current pb-0.5 opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100">
                    {{ $t('View category') }} <span aria-hidden="true">&rarr;</span>
                </span>
            </div>
        </div>
    </Link>
</template>
