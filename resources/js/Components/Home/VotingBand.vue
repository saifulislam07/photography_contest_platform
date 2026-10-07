<script setup>
import { Link } from '@inertiajs/vue3';
import { formatDate } from '@/utils/dates';

// Home page: an open People's Choice vote (Phase 22).
defineProps({ vote: { type: Object, required: true } });
</script>

<template>
    <section class="border-b border-line bg-ink text-white">
        <div class="container-page flex flex-col gap-6 py-10 md:flex-row md:items-center md:justify-between md:py-12">
            <div>
                <p class="eyebrow flex items-center gap-3 text-white/70"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $t('Public vote now open') }}</p>
                <h2 class="mt-3 font-serif text-3xl leading-tight md:text-5xl">{{ vote.name }}</h2>
                <p class="mt-3 max-w-xl text-white/75">
                    {{ $t('Choose your favourite photograph for the People\'s Choice award.') }}
                    <template v-if="vote.closesAt">{{ $t('Voting closes :date.', { date: formatDate(vote.closesAt) }) }}</template>
                </p>
            </div>
            <Link :href="vote.url" class="btn shrink-0 self-start bg-white text-ink hover:bg-accent hover:text-white md:self-auto">{{ $t('Vote now') }}</Link>
        </div>
    </section>
</template>
