<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/Components/InputError.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import Lightbox from '@/Components/Gallery/Lightbox.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDateTime } from '@/utils/dates';

// People's Choice (Phase 22): one entry of the pool with the vote form.
const props = defineProps({
    round: { type: Object, required: true },
    entry: { type: Object, required: true },
    previous: { type: Object, default: null },
    next: { type: Object, default: null },
    voted: { type: Boolean, default: false },
});

const page = usePage();
const turnstile = ref(null);
const sent = computed(() => Boolean(page.props.flash.status));
const form = useForm({ email: '', 'cf-turnstile-response': '' });

function submit() {
    form.post(route('voting.vote', [props.round.slug, props.entry.code]), {
        preserveScroll: true,
        onSuccess: () => form.reset('email'),
        onFinish: () => turnstile.value?.reset(),
    });
}

const items = computed(() => props.entry.images.map((image, i) => ({
    photo: image.photo,
    title: image.title || (props.entry.isSeries ? `${props.entry.title} — ${i + 1}/${props.entry.images.length}` : props.entry.title),
    caption: [image.caption, image.location, image.year].filter(Boolean).join(' · '),
})));
const open = ref(null);

const shareUrl = typeof window !== 'undefined' ? window.location.href.split('#')[0] : '';
const share = computed(() => {
    const url = encodeURIComponent(shareUrl);
    const text = encodeURIComponent(`${props.entry.title} — ${props.round.name}`);
    return [
        { label: 'Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${url}` },
        { label: 'X', href: `https://twitter.com/intent/tweet?url=${url}&text=${text}` },
        { label: 'WhatsApp', href: `https://wa.me/?text=${text}%20${url}` },
    ];
});
const copied = ref(false);
async function copyLink() {
    try {
        await navigator.clipboard.writeText(shareUrl);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <PublicLayout>
        <article>
            <!-- The photograph(s) -->
            <div class="bg-[#f2f0eb]">
                <div class="container-page py-6 md:py-10">
                    <p class="text-sm">
                        <Link :href="round.url" class="text-muted hover:text-ink">{{ round.name }}</Link>
                        <span class="mx-2 text-muted" aria-hidden="true">/</span>
                        <Link :href="`${round.url}#${entry.category.slug}`" class="text-muted hover:text-ink">{{ entry.category.name }}</Link>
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

            <div class="container-page grid gap-12 py-12 md:grid-cols-12 md:py-16">
                <!-- About the work -->
                <div class="md:col-span-7">
                    <p class="eyebrow text-accent">{{ $t('People\'s Choice') }} · {{ entry.category.name }}</p>
                    <h1 class="mt-3 font-serif text-4xl leading-tight font-medium tracking-tight md:text-6xl">{{ entry.title }}</h1>
                    <p class="mt-3 text-lg text-muted">
                        <template v-if="entry.photographer">{{ entry.photographer.name }}<template v-if="entry.photographer.country"> · {{ entry.photographer.country }}</template></template>
                        <template v-else>{{ $t('The photographer is named when the results are announced.') }}</template>
                    </p>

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

                <!-- Vote -->
                <aside class="md:col-span-5 md:col-start-8 lg:col-span-4 lg:col-start-9">
                    <div class="border border-line bg-white p-6 md:sticky md:top-28 md:p-8">
                        <div v-if="entry.votes !== null" class="mb-6 flex items-baseline justify-between border-b border-line pb-5">
                            <span class="eyebrow text-muted">{{ $t('Votes so far') }}</span>
                            <span class="font-serif text-4xl tabular-nums">{{ entry.votes.toLocaleString() }}</span>
                        </div>

                        <template v-if="voted">
                            <p class="flex items-center gap-2 font-serif text-2xl">
                                <svg class="size-6 text-accent" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" /></svg>
                                {{ $t('You voted for this photograph') }}
                            </p>
                            <p class="mt-2 text-sm text-muted">{{ $t('Thank you! Share it so others can vote too.') }}</p>
                        </template>

                        <template v-else-if="round.accepting">
                            <h2 class="font-serif text-2xl">{{ $t('Vote for this photograph') }}</h2>
                            <p v-if="sent" role="status" class="mt-4 border-l-2 border-green-700 bg-green-50 px-4 py-3 text-sm text-green-900">
                                {{ $page.props.flash.status }}
                            </p>
                            <form v-else novalidate class="mt-4 space-y-3" @submit.prevent="submit">
                                <label for="vote-email" class="block text-sm font-medium">{{ $t('Your email address') }}</label>
                                <input
                                    id="vote-email"
                                    v-model="form.email"
                                    type="email"
                                    required
                                    autocomplete="email"
                                    class="w-full border border-line bg-white px-4 py-3 focus:border-ink focus:outline-none"
                                    :aria-invalid="Boolean(form.errors.email)"
                                    aria-describedby="vote-help"
                                />
                                <InputError :message="form.errors.email" />
                                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                                <InputError :message="form.errors['cf-turnstile-response']" />
                                <button type="submit" :disabled="form.processing" class="btn w-full bg-ink text-white hover:bg-accent disabled:opacity-60">{{ $t('Vote') }}</button>
                                <p id="vote-help" class="text-xs leading-relaxed text-muted">
                                    {{ $t('We email you a link; your vote counts once you open it.') }}
                                    {{ round.votesPerVoter === 1 ? $t('One vote per person in each category.') : $t(':count votes per person in each category.', { count: round.votesPerVoter }) }}
                                    <span v-if="round.closesAt">{{ $t('Voting closes :date.', { date: formatDateTime(round.closesAt) }) }}</span>
                                </p>
                            </form>
                        </template>

                        <template v-else>
                            <p class="font-serif text-2xl">{{ $t('Voting has closed') }}</p>
                            <p class="mt-2 text-sm text-muted">{{ $t('Thank you to everyone who voted.') }}</p>
                        </template>

                        <div class="mt-8 border-t border-line pt-5">
                            <h2 class="eyebrow text-muted">{{ $t('Share') }}</h2>
                            <ul class="mt-3 flex flex-wrap items-center gap-4 text-sm">
                                <li v-for="item in share" :key="item.label">
                                    <a :href="item.href" target="_blank" rel="noopener noreferrer" class="border-b border-ink pb-0.5 hover:border-accent hover:text-accent">{{ item.label }}</a>
                                </li>
                                <li>
                                    <button type="button" class="border-b border-ink pb-0.5 hover:border-accent hover:text-accent" @click="copyLink">{{ copied ? $t('Link copied') : $t('Copy link') }}</button>
                                </li>
                            </ul>
                        </div>
                    </div>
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
