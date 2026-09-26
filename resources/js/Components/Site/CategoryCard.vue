<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ category: { type: Object, required: true } });
</script>

<template>
    <Link
        :href="route('categories.show', category.slug)"
        class="group flex h-full flex-col overflow-hidden rounded-xl border border-line bg-white transition hover:shadow-md focus-visible:ring-2 focus-visible:ring-accent"
    >
        <div class="aspect-[4/3] overflow-hidden bg-gray-100">
            <img
                v-if="category.cover"
                :src="category.cover.src"
                :alt="category.name"
                loading="lazy"
                decoding="async"
                width="800"
                height="600"
                class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
            />
            <div v-else class="flex h-full items-center justify-center font-serif text-2xl text-muted">{{ category.name }}</div>
        </div>
        <div class="flex flex-1 flex-col p-5">
            <div class="flex flex-wrap gap-2 text-xs">
                <span class="rounded-full bg-gray-100 px-2 py-0.5">{{ category.typeLabel }}</span>
                <span v-if="category.isMonochrome" class="rounded-full bg-gray-100 px-2 py-0.5">{{ $t('Monochrome') }}</span>
                <span v-if="category.isYouth" class="rounded-full bg-blue-50 px-2 py-0.5 text-blue-800">{{ $t('Youth') }}</span>
            </div>
            <h3 class="mt-3 font-serif text-xl font-bold group-hover:text-accent">{{ category.name }}</h3>
            <p v-if="category.prizes.length" class="mt-auto pt-4 text-sm text-muted">
                {{ category.prizes[0].title }}<template v-if="category.prizes[0].cash"> · {{ category.prizes[0].cash }}</template>
            </p>
        </div>
    </Link>
</template>
