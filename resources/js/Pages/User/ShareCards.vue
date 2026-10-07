<script setup>
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import UserLayout from '@/Layouts/UserLayout.vue';

// Share cards (Phase 24): "I entered", and after the results "Shortlisted" / "Winner",
// square for Instagram and landscape for links. Cards being drawn appear on reload.
const props = defineProps({ entries: { type: Array, required: true } });

const labels = { entered: 'I entered', shortlisted: 'Result', winner: 'Winner' };
const formats = { square: '1080 × 1080', landscape: '1200 × 630' };
const message = ref('');

// Re-check while cards are still being drawn on the queue.
let timer = null;
onMounted(() => {
    if (props.entries.some((entry) => entry.pending)) {
        timer = setTimeout(() => router.reload({ only: ['entries'] }), 5000);
    }
});
onBeforeUnmount(() => clearTimeout(timer));

const canShareFiles = typeof navigator !== 'undefined' && typeof navigator.canShare === 'function';

async function shareCard(entry, card) {
    try {
        const blob = await (await fetch(card.url)).blob();
        const file = new File([blob], `${entry.code}-${card.type}.jpg`, { type: 'image/jpeg' });

        if (canShareFiles && navigator.canShare({ files: [file] })) {
            await navigator.share({ files: [file], text: entry.title, url: entry.shareUrl });
            return;
        }
    } catch {
        // fall back to the links below
    }
    message.value = 'Your browser cannot share images directly — download the card and post it, or use the links.';
}

const shareLinks = (entry, card) => [
    { label: 'Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(entry.shareUrl)}` },
    { label: 'X', href: `https://twitter.com/intent/tweet?url=${encodeURIComponent(entry.shareUrl)}&text=${encodeURIComponent(entry.title)}` },
    { label: 'LinkedIn', href: `https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(entry.shareUrl)}` },
];
</script>

<template>
    <UserLayout :title="$t('Share cards')">
        <p class="mb-6 max-w-2xl text-muted">{{ $t('Images to share your participation — and your results, once they are announced. Square for Instagram, wide for link previews.') }}</p>
        <p v-if="message" class="mb-6 border-l-2 border-accent bg-white px-4 py-3 text-sm" role="status">{{ $t(message) }}</p>

        <div v-if="!entries.length" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('No share cards yet') }}</p>
            <p class="mt-2 text-muted">{{ $t('A card is made for every entry you have paid for.') }}</p>
        </div>

        <section v-for="entry in entries" :key="entry.code" class="mb-10">
            <h2 class="font-serif text-2xl">{{ entry.title }}</h2>
            <p class="text-sm text-muted">{{ entry.edition }} · {{ entry.category }} · <span class="font-mono">{{ entry.code }}</span></p>

            <p v-if="!entry.cards.length" class="mt-4 text-sm text-muted">{{ $t('Your cards are being made — this takes a few seconds.') }}</p>
            <div v-else class="mt-4 grid items-start gap-6 sm:grid-cols-2">
                <figure v-for="card in entry.cards" :key="card.id" class="bg-white p-3">
                    <img :src="card.url" :alt="$t(labels[card.type])" loading="lazy" class="w-full border border-line" :class="card.format === 'square' ? 'aspect-square' : 'aspect-[40/21]'" />
                    <figcaption class="mt-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                        <span><span class="font-medium">{{ $t(labels[card.type]) }}</span> <span class="text-muted">· {{ formats[card.format] }}</span></span>
                        <span class="flex flex-wrap items-center gap-3">
                            <a :href="card.download" class="btn bg-ink px-3 py-1.5 text-white hover:bg-accent">{{ $t('Download') }}</a>
                            <button type="button" class="underline underline-offset-4 hover:text-accent" @click="shareCard(entry, card)">{{ $t('Share') }}</button>
                        </span>
                    </figcaption>
                    <ul class="mt-2 flex gap-3 text-xs text-muted">
                        <li v-for="link in shareLinks(entry, card)" :key="link.label"><a :href="link.href" target="_blank" rel="noopener noreferrer" class="hover:text-accent">{{ link.label }}</a></li>
                    </ul>
                </figure>
            </div>
        </section>
    </UserLayout>
</template>
