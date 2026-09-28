<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import JudgeLayout from '@/Layouts/JudgeLayout.vue';

// A judge's own overview of a round: progress and how they spread their scores.
const props = defineProps({
    round: { type: Object, required: true },
    distribution: { type: Object, required: true }, // value => count
    comments: { type: Number, default: 0 },
});

const bars = computed(() => {
    const values = props.round.method === 'yes_no'
        ? [1, 0]
        : Array.from({ length: props.round.scaleMax - props.round.scaleMin + 1 }, (_, i) => props.round.scaleMin + i);
    const max = Math.max(1, ...Object.values(props.distribution));
    return values.map((v) => ({ label: props.round.method === 'yes_no' ? (v ? 'Yes' : 'No') : String(v), count: props.distribution[v] ?? 0, height: ((props.distribution[v] ?? 0) / max) * 100 }));
});
const percent = computed(() => (props.round.counts.all ? Math.round((props.round.counts.scored / props.round.counts.all) * 100) : 0));
</script>

<template>
    <JudgeLayout>
        <template #header>
            <div class="flex items-center gap-4 px-4 py-3 text-sm">
                <Link :href="round.urls.viewer" class="text-neutral-400 hover:text-white">← {{ $t('Back to judging') }}</Link>
                <span class="font-medium text-white">{{ round.name }}</span>
            </div>
        </template>

        <div class="mx-auto max-w-3xl px-4 py-10">
            <h1 class="text-2xl font-semibold text-white">{{ $t('Your summary') }}</h1>

            <dl class="mt-8 grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div v-for="[label, value] in [['Scored', `${round.counts.scored} / ${round.counts.all}`], ['Still to score', round.counts.unscored], ['Flagged', round.counts.flagged], ['With a note', comments]]" :key="label" class="rounded border border-white/10 p-4">
                    <dt class="text-xs uppercase tracking-wider text-neutral-500">{{ $t(label) }}</dt>
                    <dd class="mt-1 text-2xl font-semibold tabular-nums text-white">{{ value }}</dd>
                </div>
            </dl>

            <div class="mt-6 h-1.5 overflow-hidden rounded-full bg-white/10">
                <div class="h-full rounded-full bg-emerald-400" :style="{ width: percent + '%' }"></div>
            </div>

            <h2 v-if="round.method !== 'rank'" class="mt-10 text-sm uppercase tracking-wider text-neutral-500">{{ $t('How you scored') }}</h2>
            <div v-if="round.method !== 'rank'" class="mt-4 flex h-48 items-end gap-2">
                <div v-for="bar in bars" :key="bar.label" class="flex flex-1 flex-col items-center gap-1">
                    <span class="text-xs tabular-nums text-neutral-400">{{ bar.count }}</span>
                    <div class="w-full rounded-t bg-white/70" :style="{ height: Math.max(1, bar.height) + '%' }"></div>
                    <span class="text-xs text-neutral-500">{{ $t(bar.label) }}</span>
                </div>
            </div>

            <p class="mt-10 text-sm text-neutral-500">{{ $t('You can change scores until the round closes.') }}</p>
        </div>
    </JudgeLayout>
</template>
