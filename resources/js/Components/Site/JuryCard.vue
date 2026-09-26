<script setup>
defineProps({
    member: { type: Object, required: true },
    withBio: { type: Boolean, default: false },
});
</script>

<template>
    <article class="text-center">
        <img
            v-if="member.photo"
            :src="member.photo.src"
            :srcset="member.photo.srcset"
            sizes="(min-width: 768px) 200px, 40vw"
            :alt="member.name"
            loading="lazy"
            decoding="async"
            width="400"
            height="400"
            class="mx-auto aspect-square w-full max-w-48 rounded-full object-cover grayscale transition hover:grayscale-0"
        />
        <div v-else class="mx-auto flex aspect-square w-full max-w-48 items-center justify-center rounded-full bg-gray-200 font-serif text-4xl text-muted" aria-hidden="true">
            {{ member.name.charAt(0) }}
        </div>
        <h3 class="mt-4 font-serif text-lg font-bold">{{ member.name }}</h3>
        <p v-if="member.title" class="text-sm text-muted">{{ member.title }}</p>
        <p v-if="member.country" class="text-xs text-muted">{{ member.country }}</p>
        <div v-if="withBio && member.bio" class="prose-content mt-3 text-left text-sm" v-html="member.bio" />
        <a v-if="withBio && member.website" :href="member.website" target="_blank" rel="noopener noreferrer" class="mt-2 inline-block text-sm text-accent underline">
            {{ $t('Website') }}
        </a>
    </article>
</template>
