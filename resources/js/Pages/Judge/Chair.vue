<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import JudgeLayout from '@/Layouts/JudgeLayout.vue';

// The chair's review: entries any judge flagged, with the judges' notes. Still blind.
defineProps({
    round: { type: Object, required: true },
    entries: { type: Array, required: true }, // [{ entry, notes: [{ judge, value, flagged, comment }] }]
});

const preview = ref(null);
</script>

<template>
    <JudgeLayout>
        <template #header>
            <div class="flex items-center gap-4 px-4 py-3 text-sm">
                <Link :href="round.urls.viewer" class="text-neutral-400 hover:text-white">← {{ $t('Back to judging') }}</Link>
                <span class="font-medium text-white">{{ $t('Chair review') }} · {{ round.name }}</span>
            </div>
        </template>

        <div class="mx-auto max-w-5xl px-4 py-10">
            <h1 class="text-2xl font-semibold text-white">{{ $t('Flagged entries') }}</h1>
            <p class="mt-2 text-neutral-400">{{ $t('Entries a judge flagged for your attention, with the judges’ notes.') }}</p>

            <p v-if="!entries.length" class="mt-10 rounded-lg border border-white/10 p-10 text-center text-neutral-400">{{ $t('Nothing has been flagged in this round.') }}</p>

            <ul v-else class="mt-8 space-y-4">
                <li v-for="{ entry, notes } in entries" :key="entry.id" class="flex flex-col gap-4 rounded-lg border border-white/10 bg-white/3 p-4 sm:flex-row">
                    <button type="button" class="h-40 w-full shrink-0 overflow-hidden bg-black/30 sm:w-56" @click="preview = entry">
                        <img v-if="entry.images[0]?.thumb" :src="entry.images[0].thumb" alt="" class="size-full object-cover" />
                    </button>
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-sm text-neutral-400">{{ entry.code }} · {{ entry.category }}</p>
                        <p v-if="entry.title" class="text-white">{{ entry.title }}</p>
                        <ul class="mt-3 space-y-2 text-sm">
                            <li v-for="(note, i) in notes" :key="i" class="rounded bg-black/20 px-3 py-2">
                                <span class="font-medium text-neutral-200">{{ note.judge }}</span>
                                <span v-if="note.flagged" class="ml-2 text-amber-300">⚑ {{ $t('flagged') }}</span>
                                <span v-if="note.value !== null" class="ml-2 text-neutral-400">{{ $t('score') }} {{ note.value }}</span>
                                <p v-if="note.comment" class="mt-1 text-neutral-300">{{ note.comment }}</p>
                            </li>
                        </ul>
                    </div>
                </li>
            </ul>
        </div>

        <div v-if="preview" class="fixed inset-0 z-30 grid place-items-center bg-black/90 p-6" @click="preview = null">
            <img v-if="preview.images[0]?.preview" :src="preview.images[0].preview" alt="" class="max-h-full max-w-full object-contain" />
        </div>
    </JudgeLayout>
</template>
