<script setup>
import { computed } from 'vue';

// "First Prize", "Honorable mention" or "Finalist" for a gallery entry.
const props = defineProps({
    entry: { type: Object, required: true },
    light: { type: Boolean, default: false },
});

const label = computed(() => props.entry.award?.title ?? props.entry.stageLabel);
const tone = computed(() => {
    if (props.entry.stage === 'winner') return props.light ? 'bg-white text-ink' : 'bg-accent text-white';
    if (props.entry.stage === 'honorable_mention') return props.light ? 'border border-white/80 text-white' : 'border border-ink text-ink';
    return props.light ? 'text-white/80' : 'text-muted';
});
</script>

<template>
    <span class="inline-flex items-center gap-1.5 px-2 py-1 text-[11px] font-semibold tracking-[0.12em] uppercase" :class="tone">
        <svg v-if="entry.stage === 'winner'" class="size-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.47 5.01 5.53.8-4 3.9.94 5.5L10 14.1l-4.94 2.6.94-5.5-4-3.9 5.53-.8L10 1.5z" /></svg>
        {{ label }}
    </span>
</template>
