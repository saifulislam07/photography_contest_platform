<script setup>
defineProps({
    member: { type: Object, required: true },
    withBio: { type: Boolean, default: false },
});
</script>

<template>
    <article class="group">
        <div class="aspect-4/5 overflow-hidden bg-stone">
            <img
                v-if="member.photo"
                :src="member.photo.src"
                :srcset="member.photo.srcset"
                sizes="(min-width: 1024px) 300px, (min-width: 640px) 33vw, 50vw"
                :alt="member.name"
                loading="lazy"
                decoding="async"
                width="400"
                height="500"
                class="size-full object-cover grayscale transition duration-700 group-hover:scale-[1.03] group-hover:grayscale-0"
            />
            <div v-else class="flex size-full items-center justify-center font-serif text-5xl text-muted" aria-hidden="true">
                {{ member.name.charAt(0) }}
            </div>
        </div>
        <h3 class="mt-4 font-serif text-xl leading-tight">{{ member.name }}</h3>
        <p v-if="member.title" class="mt-1 text-sm text-muted">{{ member.title }}</p>
        <p v-if="member.country" class="eyebrow mt-2 text-muted">{{ member.country }}</p>
        <div v-if="withBio && member.bio" class="prose-content mt-4 text-sm text-ink/80" v-html="member.bio" />
        <a v-if="withBio && member.website" :href="member.website" target="_blank" rel="noopener noreferrer" class="eyebrow mt-3 inline-block border-b border-current pb-0.5 hover:text-accent">
            {{ $t('Website') }} &nearr;
        </a>
    </article>
</template>
