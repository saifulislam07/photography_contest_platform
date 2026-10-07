<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';
import Countdown from '@/Components/Site/Countdown.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import VoteCard from '@/Components/Voting/VoteCard.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDateTime } from '@/utils/dates';

// People's Choice (Phase 22): the pool of a public vote, per category.
const props = defineProps({
    round: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    voted: { type: Array, default: () => [] },
});

const entryCount = computed(() => props.categories.reduce((sum, category) => sum + category.entries.length, 0));
const steps = [
    { title: 'Choose a photograph', text: 'Open the one you love most and press “Vote”.' },
    { title: 'Enter your email', text: 'We send you a link — no account, no password.' },
    { title: 'Confirm', text: 'Your vote counts once you open the link in your inbox.' },
];
</script>

<template>
    <PublicLayout>
        <template v-if="!round">
            <PageHeader :eyebrow="$page.props.app.name" :title="$t('People\'s Choice')" :lead="$t('There is no public vote right now. When the People\'s Choice vote opens, the shortlisted photographs will be here for you to choose from.')" />
            <div class="container-page py-14">
                <Link v-if="$page.props.galleryPublished" :href="route('winners')" class="btn bg-ink text-white hover:bg-accent">{{ $t('See the winners') }}</Link>
            </div>
        </template>

        <template v-else>
            <PageHeader :eyebrow="$t('People\'s Choice · :edition', { edition: round.edition.name })" :title="round.name" :lead="round.description || $t('Choose your favourite photographs. The entry with the most votes wins the People\'s Choice award.')">
                <div class="mt-10 flex flex-wrap items-end gap-x-12 gap-y-6">
                    <div v-if="round.accepting && round.closesAt" class="min-w-0 max-w-full">
                        <!-- max-w-full: the four counters must shrink, not push the page wider, at 360 px. -->
                        <Countdown :target="round.closesAt" :timezone="round.edition.timezone" :label="$t('Voting closes in')" />
                    </div>
                    <p v-else class="text-lg">
                        <span class="eyebrow block text-muted">{{ $t('Voting has closed') }}</span>
                        <span v-if="round.closesAt" class="mt-1 block">{{ formatDateTime(round.closesAt) }}</span>
                    </p>
                    <dl class="flex gap-10 text-sm">
                        <div><dt class="eyebrow text-muted">{{ $t('Photographs') }}</dt><dd class="mt-1 font-serif text-3xl tabular-nums">{{ entryCount }}</dd></div>
                        <div v-if="round.totalVotes !== null"><dt class="eyebrow text-muted">{{ $t('Votes so far') }}</dt><dd class="mt-1 font-serif text-3xl tabular-nums">{{ round.totalVotes.toLocaleString() }}</dd></div>
                    </dl>
                </div>
            </PageHeader>

            <!-- The People's Choice winner, once announced -->
            <section v-if="round.winner" class="border-b border-line bg-[#f2f0eb]">
                <div class="container-page grid items-center gap-8 py-12 md:grid-cols-2 md:py-16">
                    <Link :href="round.winner.url" class="block overflow-hidden bg-line">
                        <GalleryPhoto v-if="round.winner.photo" :photo="round.winner.photo" sizes="(min-width: 768px) 50vw, 100vw" img-class="h-auto w-full" />
                    </Link>
                    <div>
                        <p class="eyebrow text-accent">{{ round.winner.prize }}</p>
                        <h2 class="mt-3 font-serif text-4xl leading-tight md:text-5xl">{{ round.winner.title }}</h2>
                        <p class="mt-3 text-lg text-muted">
                            <template v-if="round.winner.photographer">{{ round.winner.photographer.name }} · </template>{{ round.winner.category.name }}
                        </p>
                        <p v-if="round.winner.votes !== null" class="mt-6 text-muted">{{ $t(':count votes', { count: round.winner.votes.toLocaleString() }) }}</p>
                    </div>
                </div>
            </section>

            <!-- How it works -->
            <section v-if="round.accepting" class="border-b border-line">
                <div class="container-page grid gap-8 py-10 md:grid-cols-[1fr_3fr] md:py-12">
                    <div>
                        <p class="eyebrow text-muted">{{ $t('How to vote') }}</p>
                        <p class="mt-2 text-sm text-muted">
                            {{ round.votesPerVoter === 1 ? $t('One vote per person in each category.') : $t(':count votes per person in each category.', { count: round.votesPerVoter }) }}
                        </p>
                    </div>
                    <ol class="grid gap-6 sm:grid-cols-3">
                        <li v-for="(step, i) in steps" :key="step.title" class="flex gap-4">
                            <span class="font-serif text-3xl text-accent tabular-nums">{{ i + 1 }}</span>
                            <span>
                                <span class="block font-medium">{{ $t(step.title) }}</span>
                                <span class="block text-sm text-muted">{{ $t(step.text) }}</span>
                            </span>
                        </li>
                    </ol>
                </div>
            </section>

            <!-- Category jump links -->
            <nav v-if="categories.length > 1" class="sticky top-16 z-30 border-b border-line bg-paper/95 backdrop-blur md:top-[4.5rem]" :aria-label="$t('Categories')">
                <ul class="container-page flex gap-6 overflow-x-auto py-3 text-[12px] font-medium tracking-[0.12em] whitespace-nowrap uppercase [scrollbar-width:none]">
                    <li v-for="category in categories" :key="category.slug">
                        <a :href="`#${category.slug}`" class="text-ink/70 hover:text-accent">{{ category.name }} <span class="text-muted">{{ category.entries.length }}</span></a>
                    </li>
                </ul>
            </nav>

            <section v-for="(category, c) in categories" :id="category.slug" :key="category.slug" class="scroll-mt-32 border-b border-line">
                <div class="container-page py-14 md:py-20">
                    <h2 class="mb-10 font-serif text-3xl md:text-5xl">{{ category.name }}</h2>
                    <div class="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                        <VoteCard
                            v-for="(entry, i) in category.entries"
                            :key="entry.code"
                            :entry="entry"
                            :voted="voted.includes(entry.code)"
                            :eager="c === 0 && i < 3"
                        />
                    </div>
                </div>
            </section>

            <section class="container-page py-12 text-sm text-muted">
                <p class="max-w-3xl">
                    {{ $t('Votes are confirmed by email and checked for abuse; suspicious votes can be voided. We do not store your email address or IP address — only the email domain (such as gmail.com) and one-way codes that stop anyone voting twice.') }}
                </p>
            </section>
        </template>
    </PublicLayout>
</template>
