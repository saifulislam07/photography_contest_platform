<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// People's Choice (Phase 22): the page the emailed link opens. Confirming is a button,
// so mail scanners that open every link cannot confirm a vote by themselves.
const props = defineProps({
    state: { type: String, required: true }, // ready | confirmed | already_confirmed | category_full | expired | closed | unavailable | invalid
    counts: { type: Boolean, default: false },
    message: { type: String, default: null },
    token: { type: String, required: true },
    entry: { type: Object, default: null },
    round: { type: Object, default: null },
});

const form = useForm({});
const confirm = () => form.post(route('voting.confirm.store', props.token));
</script>

<template>
    <PublicLayout>
        <section class="container-page grid min-h-[60svh] items-center gap-10 py-14 md:grid-cols-2 md:py-24">
            <div v-if="entry?.photo" class="overflow-hidden bg-line">
                <GalleryPhoto :photo="entry.photo" eager sizes="(min-width: 768px) 50vw, 100vw" img-class="h-auto w-full" />
            </div>

            <div :class="entry?.photo ? '' : 'md:col-span-2 max-w-2xl'">
                <p class="eyebrow text-accent">{{ round?.name ?? $t('People\'s Choice') }}</p>

                <template v-if="state === 'ready'">
                    <h1 class="mt-4 font-serif text-4xl leading-tight md:text-6xl">{{ $t('Confirm your vote') }}</h1>
                    <p v-if="entry" class="mt-4 text-lg text-muted">{{ $t('You are voting for “:title” (:category).', { title: entry.title, category: entry.category.name }) }}</p>
                    <button type="button" :disabled="form.processing" class="btn mt-8 bg-ink px-8 text-white hover:bg-accent disabled:opacity-60" @click="confirm">
                        {{ $t('Confirm my vote') }}
                    </button>
                </template>

                <template v-else>
                    <h1 class="mt-4 font-serif text-4xl leading-tight md:text-6xl">{{ counts ? $t('Thank you!') : $t('Not counted') }}</h1>
                    <p class="mt-4 text-lg" :class="counts ? 'text-ink' : 'text-muted'" role="status">{{ message }}</p>
                    <p v-if="counts && entry" class="mt-2 text-muted">{{ $t('Your vote for “:title” is in.', { title: entry.title }) }}</p>
                </template>

                <div class="mt-10 flex flex-wrap gap-6 text-sm">
                    <Link v-if="entry && round?.public" :href="entry.url" class="border-b border-ink pb-0.5 hover:border-accent hover:text-accent">{{ counts ? $t('Share this photograph') : $t('Back to the photograph') }}</Link>
                    <Link v-if="round?.public" :href="round.url" class="border-b border-ink pb-0.5 hover:border-accent hover:text-accent">{{ $t('See all photographs') }}</Link>
                </div>
            </div>
        </section>
    </PublicLayout>
</template>
