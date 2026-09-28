<script setup>
import { Link } from '@inertiajs/vue3';
import Sortable from 'sortablejs';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import JudgeLayout from '@/Layouts/JudgeLayout.vue';
import { trans } from '@/i18n';
import { api } from '@/utils/uploadApi';

// Final rounds with few entries: put them in order, best first (drag, or ↑/↓ with the buttons).
const props = defineProps({
    round: { type: Object, required: true },
    ranking: { type: Array, required: true },
});

// Start from the judge's saved order, unranked entries last.
const list = ref([...props.ranking].sort((a, b) => (a.score?.value ?? 999) - (b.score?.value ?? 999)));
const listEl = ref(null);
const status = ref(props.ranking.every((e) => e.score?.value) ? 'saved' : 'unsaved');
const error = ref('');
const preview = ref(null);
let sortable;

function move(index, step) {
    const target = index + step;
    if (target < 0 || target >= list.value.length) return;
    const copy = [...list.value];
    [copy[index], copy[target]] = [copy[target], copy[index]];
    list.value = copy;
    status.value = 'unsaved';
}

async function save() {
    status.value = 'saving';
    error.value = '';
    try {
        await api('PUT', props.round.urls.rank, { order: list.value.map((e) => e.id) });
        status.value = 'saved';
    } catch (e) {
        status.value = 'unsaved';
        error.value = e.message;
    }
}

onMounted(() => {
    sortable = Sortable.create(listEl.value, {
        animation: 150,
        handle: '[data-handle]',
        onEnd: ({ oldIndex, newIndex }) => {
            if (oldIndex === newIndex) return;
            const copy = [...list.value];
            copy.splice(newIndex, 0, copy.splice(oldIndex, 1)[0]);
            list.value = copy;
            status.value = 'unsaved';
        },
    });
});
onBeforeUnmount(() => sortable?.destroy());

const statusLabel = computed(() => ({ saved: trans('Order saved'), saving: trans('Saving…'), unsaved: trans('Not saved yet') }[status.value]));
</script>

<template>
    <JudgeLayout>
        <template #header>
            <div class="flex flex-wrap items-center gap-4 px-4 py-3 text-sm">
                <Link :href="round.urls.dashboard" class="text-neutral-400 hover:text-white">← {{ $t('My rounds') }}</Link>
                <span class="font-medium text-white">{{ round.name }}</span>
                <span class="ml-auto" :class="status === 'saved' ? 'text-neutral-500' : 'text-amber-300'">{{ statusLabel }}</span>
                <button type="button" class="rounded bg-white px-4 py-1.5 font-medium text-black disabled:opacity-40" :disabled="status === 'saving'" @click="save">{{ $t('Save order') }}</button>
            </div>
        </template>

        <div class="mx-auto max-w-4xl px-4 py-8">
            <p class="mb-6 text-neutral-400">{{ $t('Drag the entries into order, best first. Click an image to see it large.') }}</p>
            <p v-if="error" class="mb-4 text-red-300">{{ error }}</p>

            <ol ref="listEl" class="space-y-2">
                <li v-for="(entry, index) in list" :key="entry.id" class="flex items-center gap-4 rounded border border-white/10 bg-white/3 p-2">
                    <button type="button" data-handle class="cursor-grab px-2 text-neutral-500 hover:text-white" :aria-label="$t('Drag to reorder')">⋮⋮</button>
                    <span class="w-8 text-center text-lg font-semibold tabular-nums text-white">{{ index + 1 }}</span>
                    <button type="button" class="h-20 w-28 shrink-0 overflow-hidden bg-black/30" @click="preview = entry">
                        <img v-if="entry.images[0]?.thumb" :src="entry.images[0].thumb" alt="" class="size-full object-cover" />
                    </button>
                    <div class="min-w-0 flex-1">
                        <p class="font-mono text-sm text-neutral-400">{{ entry.code }}</p>
                        <p v-if="entry.title" class="truncate text-white">{{ entry.title }}</p>
                    </div>
                    <div class="flex flex-col">
                        <button type="button" class="px-2 text-neutral-400 hover:text-white disabled:opacity-20" :disabled="index === 0" :aria-label="$t('Move up')" @click="move(index, -1)">▲</button>
                        <button type="button" class="px-2 text-neutral-400 hover:text-white disabled:opacity-20" :disabled="index === list.length - 1" :aria-label="$t('Move down')" @click="move(index, 1)">▼</button>
                    </div>
                </li>
            </ol>
        </div>

        <div v-if="preview" class="fixed inset-0 z-30 grid place-items-center bg-black/90 p-6" @click="preview = null">
            <img v-if="preview.images[0]?.preview" :src="preview.images[0].preview" alt="" class="max-h-full max-w-full object-contain" />
        </div>
    </JudgeLayout>
</template>
