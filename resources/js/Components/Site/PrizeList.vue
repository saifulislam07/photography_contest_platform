<script setup>
defineProps({
    prizes: { type: Array, required: true },
    showDescription: { type: Boolean, default: true },
});
</script>

<template>
    <ol class="border-t border-ink">
        <li v-for="(prize, index) in prizes" :key="index" class="grid grid-cols-[3rem_1fr] gap-x-4 border-b border-line py-5 sm:grid-cols-[4rem_1fr_auto]">
            <span class="font-serif text-3xl leading-none text-muted tabular-nums" :aria-label="$t('Rank :rank', { rank: prize.rank })">
                {{ String(prize.rank).padStart(2, '0') }}
            </span>
            <div class="min-w-0">
                <p class="font-serif text-xl">{{ prize.title }}</p>
                <div v-if="showDescription && prize.description" class="prose-content mt-2 text-sm text-muted" v-html="prize.description" />
            </div>
            <p v-if="prize.cash" class="col-start-2 mt-2 font-serif text-2xl tabular-nums sm:col-start-3 sm:mt-0 sm:text-right">{{ prize.cash }}</p>
        </li>
    </ol>
</template>
