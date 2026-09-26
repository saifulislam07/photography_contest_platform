<script setup>
defineProps({
    prizes: { type: Array, required: true },
    showDescription: { type: Boolean, default: true },
});
</script>

<template>
    <ol class="divide-y divide-line">
        <li v-for="(prize, index) in prizes" :key="index" class="flex gap-4 py-3">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-ink text-sm font-bold text-white" :aria-label="$t('Rank :rank', { rank: prize.rank })">
                {{ prize.rank }}
            </span>
            <div class="min-w-0">
                <p class="font-semibold">
                    {{ prize.title }}
                    <span v-if="prize.cash" class="ml-2 font-normal text-accent">{{ prize.cash }}</span>
                </p>
                <div v-if="showDescription && prize.description" class="prose-content mt-1 text-sm text-muted" v-html="prize.description" />
            </div>
        </li>
    </ol>
</template>
