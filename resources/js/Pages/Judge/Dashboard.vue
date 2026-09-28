<script setup>
import { Link } from '@inertiajs/vue3';
import JudgeLayout from '@/Layouts/JudgeLayout.vue';
import { formatDateTime } from '@/utils/dates';

defineProps({
    rounds: { type: Array, required: true },
});

const percent = (round) => (round.assigned ? Math.round((round.scored / round.assigned) * 100) : 0);
</script>

<template>
    <JudgeLayout>
        <template #header>
            <div class="flex items-center justify-between px-4 py-3 text-sm">
                <span class="font-medium">{{ $t('Judging') }}</span>
                <span class="flex items-center gap-4">
                    <span class="text-neutral-500">{{ $page.props.auth.user.name }}</span>
                    <Link :href="route('logout')" method="post" as="button" class="text-neutral-400 hover:text-white">{{ $t('Log out') }}</Link>
                </span>
            </div>
        </template>

        <div class="mx-auto max-w-4xl px-4 py-12">
            <h1 class="text-2xl font-semibold text-white">{{ $t('My rounds') }}</h1>
            <p class="mt-2 text-neutral-400">{{ $t('Judging is blind: you will never see who made an image. Press ? inside a round for the keyboard shortcuts.') }}</p>

            <div v-if="!rounds.length" class="mt-10 rounded-lg border border-white/10 p-10 text-center text-neutral-400">
                {{ $t('No round is open for you right now. We email you when one opens.') }}
            </div>

            <ul v-else class="mt-8 space-y-4">
                <li v-for="round in rounds" :key="round.id" class="rounded-lg border border-white/10 bg-white/3 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-xs uppercase tracking-wider text-neutral-500">{{ round.edition }} · {{ round.category }}</p>
                            <h2 class="mt-1 text-lg font-medium text-white">{{ round.name }}</h2>
                            <p class="mt-1 text-sm text-neutral-400">
                                {{ $t(':scored of :total scored', { scored: round.scored, total: round.assigned }) }}
                                <span v-if="round.flagged"> · {{ $t(':count flagged', { count: round.flagged }) }}</span>
                                <span v-if="round.closesAt"> · {{ $t('closes :date', { date: formatDateTime(round.closesAt, { timeZone: round.timezone, withZone: true }) }) }}</span>
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <Link v-if="round.isChair" :href="route('judge.rounds.chair', round.id)" class="rounded border border-white/20 px-4 py-2 text-sm text-neutral-200 hover:bg-white/10">{{ $t('Chair review') }}</Link>
                            <Link :href="route('judge.rounds.show', round.id)" class="rounded bg-white px-4 py-2 text-sm font-medium text-black hover:bg-neutral-200">
                                {{ round.scored ? $t('Continue') : $t('Start') }}
                            </Link>
                        </div>
                    </div>
                    <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-white/10">
                        <div class="h-full rounded-full bg-emerald-400 transition-all" :style="{ width: percent(round) + '%' }"></div>
                    </div>
                </li>
            </ul>
        </div>
    </JudgeLayout>
</template>
