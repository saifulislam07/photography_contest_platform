<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import VirtualGrid from '@/Components/Judge/VirtualGrid.vue';
import { trans } from '@/i18n';
import JudgeLayout from '@/Layouts/JudgeLayout.vue';
import { formatDateTime } from '@/utils/dates';
import { createScoreQueue } from '@/utils/scoreQueue';
import { api } from '@/utils/uploadApi';

// Blind judging viewer: one entry at a time, keyboard first (press ? for the keys).
const props = defineProps({
    round: { type: Object, required: true },
});

const isYesNo = props.round.method === 'yes_no';
const scale = isYesNo ? [] : Array.from({ length: props.round.scaleMax - props.round.scaleMin + 1 }, (_, i) => props.round.scaleMin + i);

// --- Entries (all pages, loaded in the background) ------------------------------------
const items = ref([]);
const loaded = ref(false);
const loadError = ref('');
const serverCounts = reactive({ ...props.round.counts });
// Counted from the loaded entries (optimistic, instant); the server's numbers until every page is in.
const counts = computed(() => {
    if (!loaded.value || items.value.length < serverCounts.all) return serverCounts;
    const scored = items.value.filter(isScored).length;
    return { all: items.value.length, scored, unscored: items.value.length - scored, flagged: items.value.filter((i) => i.score.flagged).length };
});

function decorate(entry, page, expiresAt) {
    const pending = queue.pendingFor(entry.id);
    const score = { value: null, comment: null, flagged: false, ...(entry.score ?? {}), ...(pending ?? {}) };
    return { ...entry, score, _page: page, _expires: Date.parse(expiresAt) };
}

async function fetchPage(page) {
    const data = await api('GET', `${props.round.urls.entries}?page=${page}&per_page=100`);
    Object.assign(serverCounts, data.pagination.counts);
    return data;
}

async function loadAll() {
    try {
        const first = await fetchPage(1);
        items.value = first.data.map((e) => decorate(e, 1, first.pagination.expiresAt));
        currentId.value = firstUnscored() ?? items.value[0]?.id ?? null;
        loaded.value = true;
        for (let page = 2; page <= first.pagination.lastPage; page++) {
            const next = await fetchPage(page);
            items.value.push(...next.data.map((e) => decorate(e, page, next.pagination.expiresAt)));
        }
        queue.flush();
    } catch (error) {
        loadError.value = error.message;
    }
}

// Signed image URLs expire after a few minutes: refresh the page an entry came from.
const refreshing = new Set();
async function refreshUrls(item) {
    if (!item || refreshing.has(item._page)) return;
    refreshing.add(item._page);
    try {
        const data = await fetchPage(item._page);
        const fresh = new Map(data.data.map((e) => [e.id, e]));
        items.value.forEach((existing) => {
            const entry = fresh.get(existing.id);
            if (entry) Object.assign(existing, { images: entry.images, _expires: Date.parse(data.pagination.expiresAt) });
        });
    } finally {
        refreshing.delete(item._page);
    }
}

// --- Filters and navigation -------------------------------------------------------------
const filter = ref('all');
const filters = [
    { key: 'all', label: 'All' },
    { key: 'unscored', label: 'Unscored' },
    { key: 'scored', label: 'Scored' },
    { key: 'flagged', label: 'Flagged' },
];
const isScored = (item) => item.score.value !== null && item.score.value !== undefined;
const matches = (item, key = filter.value) =>
    key === 'all' || (key === 'unscored' && !isScored(item)) || (key === 'scored' && isScored(item)) || (key === 'flagged' && item.score.flagged);
const visible = computed(() => items.value.filter((item) => matches(item)));

const currentId = ref(null);
const current = computed(() => items.value.find((item) => item.id === currentId.value) ?? null);
const position = computed(() => visible.value.findIndex((item) => item.id === currentId.value));
const imageIndex = ref(0);
const image = computed(() => current.value?.images[imageIndex.value] ?? current.value?.images[0] ?? null);

function go(step) {
    const list = visible.value;
    if (!list.length) return;
    let index = position.value;
    if (index < 0) {
        // The current entry left the filter (e.g. just scored while viewing "unscored").
        const order = items.value.findIndex((item) => item.id === currentId.value);
        index = list.findIndex((item) => items.value.indexOf(item) > order) - (step > 0 ? 1 : 0);
    }
    const next = list[(index + step + list.length) % list.length];
    open(next.id);
}

function firstUnscored(afterId = null) {
    const start = afterId === null ? 0 : items.value.findIndex((item) => item.id === afterId) + 1;
    const ordered = [...items.value.slice(start), ...items.value.slice(0, start)];
    return ordered.find((item) => !isScored(item) && item.id !== afterId)?.id ?? null;
}

function open(id) {
    currentId.value = id;
    imageIndex.value = 0;
    zoom.value = false;
    gridOpen.value = false;
}

watch(filter, () => {
    if (!current.value || !matches(current.value)) currentId.value = visible.value[0]?.id ?? currentId.value;
});

// --- Scoring ------------------------------------------------------------------------------
const autoAdvance = ref(true);
const commentOpen = ref(false);
const commentField = ref(null);
const draftComment = ref('');
const flash = ref('');

const queue = createScoreQueue({
    storageKey: `judge-queue-${props.round.id}`,
    batchUrl: props.round.urls.scores,
    onSaved: (_id, _score, fresh) => {
        if (fresh) Object.assign(serverCounts, fresh);
    },
    onRejected: (id) => refreshUrls(items.value.find((item) => item.id === id)),
});

function update(patch) {
    if (!current.value) return;
    Object.assign(current.value.score, patch);
    queue.enqueue(current.value.id, patch);
}

function setScore(value) {
    if (!current.value) return;
    update({ value });
    flash.value = isYesNo ? (value ? trans('Yes') : trans('No')) : String(value);
    setTimeout(() => (flash.value = ''), 700);
    if (autoAdvance.value) {
        const next = firstUnscored(current.value.id);
        // A short pause shows the score; a key pressed meanwhile moves on first (see onKey).
        if (next !== null) {
            clearTimeout(advanceTimer);
            pendingAdvance = () => open(next);
            advanceTimer = setTimeout(runPendingAdvance, 150);
        }
    }
}

let advanceTimer = null;
let pendingAdvance = null;
function runPendingAdvance() {
    clearTimeout(advanceTimer);
    const step = pendingAdvance;
    pendingAdvance = null;
    step?.();
}

function toggleFlag() {
    update({ flagged: !current.value?.score.flagged });
}

function openComment() {
    draftComment.value = current.value?.score.comment ?? '';
    commentOpen.value = true;
    nextTick(() => commentField.value?.focus());
}

function saveComment() {
    if (current.value && (draftComment.value || null) !== (current.value.score.comment || null)) update({ comment: draftComment.value || null });
    commentOpen.value = false;
}

// Number keys: 1–9 directly; 0 means 10 on a 1–10 scale; larger scales take two digits.
let digits = '';
let digitTimer = null;
function typeDigit(d) {
    const { scaleMin: min, scaleMax: max } = props.round;
    clearTimeout(digitTimer);
    if (max === 10 && min >= 1 && digits === '' && d === '0') return setScore(10);
    digits += d;
    const n = Number(digits);
    const commit = () => {
        const value = Number(digits);
        digits = '';
        if (value >= min && value <= max) setScore(value);
    };
    if (max <= 10 || n * 10 > max) return commit();
    digitTimer = setTimeout(commit, 650);
}

// --- Viewing: zoom, pan, fullscreen, series ---------------------------------------------
const stage = ref(null);
const zoom = ref(false);
const pan = reactive({ x: 50, y: 50 });
const gridOpen = ref(false);
const legendOpen = ref(false);
const conflictOpen = ref(false);
const conflictReason = ref('');

function toggleFullscreen() {
    if (document.fullscreenElement) document.exitFullscreen();
    else document.documentElement.requestFullscreen?.();
}

function onPointerMove(event) {
    if (!zoom.value || !stage.value) return;
    const rect = stage.value.getBoundingClientRect();
    pan.x = Math.min(100, Math.max(0, ((event.clientX - rect.left) / rect.width) * 100));
    pan.y = Math.min(100, Math.max(0, ((event.clientY - rect.top) / rect.height) * 100));
}

// Keep the next three entries' images warm in the browser cache.
watch(current, (item) => {
    if (!item) return;
    if (Date.now() > item._expires) refreshUrls(item);
    const index = visible.value.findIndex((v) => v.id === item.id);
    visible.value.slice(index + 1, index + 4).forEach((next) => next.images.slice(0, 3).forEach((img) => img.preview && (new Image().src = img.preview)));
});

function declareConflict() {
    if (!current.value || !conflictReason.value.trim()) return;
    const id = current.value.id;
    router.post(props.round.urls.conflict.replace('__ID__', id), { reason: conflictReason.value }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            conflictOpen.value = false;
            conflictReason.value = '';
            const next = firstUnscored(id) ?? visible.value.find((item) => item.id !== id)?.id ?? null;
            items.value = items.value.filter((item) => item.id !== id);
            serverCounts.all = Math.max(0, serverCounts.all - 1);
            currentId.value = next;
        },
    });
}

// --- Keyboard ------------------------------------------------------------------------------
function onKey(event) {
    const typing = ['TEXTAREA', 'INPUT', 'SELECT'].includes(event.target.tagName);
    if (typing) {
        if (event.key === 'Escape') {
            event.target.blur();
            if (commentOpen.value) saveComment();
            conflictOpen.value = false;
        }
        if (commentOpen.value && event.key === 'Enter' && (event.metaKey || event.ctrlKey)) saveComment();
        return;
    }
    if (event.metaKey || event.ctrlKey || event.altKey) return;

    // Fast typists: finish the move to the next entry before acting on the new key.
    if (pendingAdvance && event.key !== '?' && event.key !== 'Escape') runPendingAdvance();

    const key = event.key;
    const handled = () => event.preventDefault();

    if (key === '?') return handled(), (legendOpen.value = !legendOpen.value);
    if (key === 'Escape') return (legendOpen.value = false), (gridOpen.value = false), (zoom.value = false);
    if (key === 'ArrowRight') return handled(), go(1);
    if (key === 'ArrowLeft') return handled(), go(-1);
    if (key === 'ArrowDown' && current.value?.isSeries) return handled(), (imageIndex.value = Math.min(current.value.images.length - 1, imageIndex.value + 1));
    if (key === 'ArrowUp' && current.value?.isSeries) return handled(), (imageIndex.value = Math.max(0, imageIndex.value - 1));

    switch (key.toLowerCase()) {
        case 'f': return handled(), toggleFullscreen();
        case 'z': return handled(), (zoom.value = !zoom.value);
        case 'g': return handled(), (gridOpen.value = !gridOpen.value);
        case 'c': return handled(), openComment();
        case 'r': return handled(), toggleFlag();
        case 's': return handled(), go(1);
        case 'a': return handled(), (autoAdvance.value = !autoAdvance.value);
        case 'y': if (isYesNo) return handled(), setScore(1); break;
        case 'n': if (isYesNo) return handled(), setScore(0); break;
        case 'backspace': case 'delete': return handled(), update({ value: null });
    }

    if (!isYesNo && /^[0-9]$/.test(key)) return handled(), typeDigit(key);
}

onMounted(() => {
    window.addEventListener('keydown', onKey);
    loadAll();
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    queue.dispose();
});

const saveLabel = computed(() => ({
    saved: queue.state.pending ? trans('Saving…') : trans('All saved'),
    closed: trans('The round is closed — changes can no longer be saved'),
    saving: trans('Saving…'),
    retrying: trans(':count waiting to save — retrying', { count: queue.state.pending }),
    offline: trans('Offline — :count saved on this device', { count: queue.state.pending }),
}[queue.state.status]));

const shortcuts = computed(() => [
    ['← →', 'Previous / next entry'],
    ...(isYesNo ? [['Y / N', 'Yes / no']] : [[`${props.round.scaleMin}–${Math.min(9, props.round.scaleMax)}${props.round.scaleMax === 10 ? ', 0 = 10' : ''}`, 'Score']]),
    ['Backspace', 'Clear score'],
    ['S', 'Skip'],
    ['C', 'Comment (Esc saves)'],
    ['R', 'Flag for the chair'],
    ['Z', 'Zoom to 100% (move the mouse to pan)'],
    ['F', 'Fullscreen'],
    ['↑ ↓', 'Images of a series'],
    ['G', 'Grid of all entries'],
    ['A', 'Jump to next unscored after scoring (on/off)'],
    ['?', 'This help'],
]);
</script>

<template>
    <JudgeLayout>
        <template #header>
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 px-4 py-2 text-sm">
                <Link :href="round.urls.dashboard" class="text-neutral-400 hover:text-white">← {{ $t('My rounds') }}</Link>
                <span class="font-medium text-white">{{ round.name }}</span>
                <span class="text-neutral-500">{{ counts.scored }} / {{ counts.all }} {{ $t('scored') }}</span>

                <nav class="flex gap-1" :aria-label="$t('Filter')">
                    <button
                        v-for="f in filters"
                        :key="f.key"
                        type="button"
                        class="rounded px-2 py-1 text-xs"
                        :class="filter === f.key ? 'bg-white text-black' : 'text-neutral-400 hover:text-white'"
                        @click="filter = f.key"
                    >
                        {{ $t(f.label) }} <span class="tabular-nums opacity-60">{{ counts[f.key] }}</span>
                    </button>
                </nav>

                <div class="ml-auto flex items-center gap-4 text-xs">
                    <span :class="queue.state.status === 'saved' && !queue.state.pending ? 'text-neutral-500' : 'text-amber-300'" role="status" aria-live="polite">
                        <span class="mr-1 inline-block size-1.5 rounded-full" :class="queue.state.status === 'saved' && !queue.state.pending ? 'bg-emerald-400' : 'bg-amber-300'"></span>{{ saveLabel }}
                    </span>
                    <label class="flex cursor-pointer items-center gap-1.5 text-neutral-400">
                        <input v-model="autoAdvance" type="checkbox" class="accent-white" /> {{ $t('Auto-advance') }}
                    </label>
                    <button type="button" class="text-neutral-400 hover:text-white" @click="gridOpen = !gridOpen">{{ $t('Grid') }} (G)</button>
                    <Link :href="round.urls.summary" class="text-neutral-400 hover:text-white">{{ $t('Summary') }}</Link>
                    <Link v-if="round.urls.chair" :href="round.urls.chair" class="text-neutral-400 hover:text-white">{{ $t('Chair review') }}</Link>
                    <button type="button" class="rounded border border-white/20 px-1.5 text-neutral-300 hover:text-white" :aria-label="$t('Keyboard shortcuts')" @click="legendOpen = !legendOpen">?</button>
                </div>
            </div>
        </template>

        <div class="flex h-[calc(100vh-49px)] min-h-0">
            <!-- Image stage -->
            <section class="relative flex min-w-0 flex-1 flex-col">
                <div v-if="loadError" class="m-auto text-center text-neutral-400">{{ loadError }}</div>
                <div v-else-if="!loaded" class="m-auto text-neutral-500">{{ $t('Loading entries…') }}</div>
                <div v-else-if="!current" class="m-auto max-w-md text-center text-neutral-400">
                    <p class="text-lg text-white">{{ filter === 'all' ? $t('No entries in your list.') : $t('Nothing here.') }}</p>
                    <p v-if="counts.unscored === 0 && counts.all > 0" class="mt-2">{{ $t('You have scored every entry. You can still change scores until the round closes.') }}</p>
                </div>
                <template v-else>
                    <div
                        ref="stage"
                        class="relative min-h-0 flex-1 overflow-hidden"
                        :class="zoom ? 'cursor-move' : 'cursor-zoom-in'"
                        @mousemove="onPointerMove"
                        @click="zoom = !zoom"
                    >
                        <img
                            v-if="image?.preview"
                            :key="image.preview"
                            :src="image.preview"
                            alt=""
                            draggable="false"
                            class="absolute select-none"
                            :class="zoom ? 'max-w-none' : 'inset-0 m-auto size-full object-contain p-4'"
                            :style="zoom ? { left: pan.x + '%', top: pan.y + '%', transform: `translate(-${pan.x}%, -${pan.y}%)` } : {}"
                            @error="refreshUrls(current)"
                        />
                        <div v-if="flash" class="pointer-events-none absolute inset-0 grid place-items-center">
                            <span class="rounded-full bg-black/70 px-6 py-3 text-4xl font-semibold text-white tabular-nums">{{ flash }}</span>
                        </div>
                    </div>

                    <!-- Series: filmstrip -->
                    <div v-if="current.isSeries" class="flex shrink-0 gap-2 overflow-x-auto border-t border-white/10 px-4 py-2">
                        <button
                            v-for="(img, i) in current.images"
                            :key="img.position"
                            type="button"
                            class="h-16 shrink-0 overflow-hidden bg-black/30"
                            :class="i === imageIndex ? 'ring-2 ring-white' : 'opacity-60 hover:opacity-100'"
                            :style="{ aspectRatio: img.ratio || 1.5 }"
                            @click.stop="imageIndex = i"
                        >
                            <img v-if="img.thumb" :src="img.thumb" alt="" class="size-full object-cover" />
                        </button>
                    </div>

                    <footer class="flex shrink-0 items-center justify-between gap-4 border-t border-white/10 px-4 py-2 text-sm">
                        <button type="button" class="text-neutral-400 hover:text-white" @click="go(-1)">← {{ $t('Previous') }}</button>
                        <p class="min-w-0 truncate text-center">
                            <span class="font-mono text-neutral-400">{{ current.code }}</span>
                            <span v-if="current.title" class="ml-3 text-white">{{ current.title }}</span>
                            <span v-if="image?.title" class="ml-2 text-neutral-400">· {{ image.title }}</span>
                            <span class="ml-3 text-neutral-500 tabular-nums">{{ position + 1 }} / {{ visible.length }}</span>
                        </p>
                        <button type="button" class="text-neutral-400 hover:text-white" @click="go(1)">{{ $t('Next') }} →</button>
                    </footer>
                </template>

                <!-- Grid overlay -->
                <div v-if="gridOpen && loaded" class="absolute inset-0 z-10 bg-judge-bg p-4">
                    <VirtualGrid :items="visible" :current-id="currentId" @open="open" />
                </div>
            </section>

            <!-- Scoring panel -->
            <aside v-if="current" class="flex w-72 shrink-0 flex-col gap-5 overflow-y-auto border-l border-white/10 p-4 text-sm xl:w-80">
                <div>
                    <p class="text-xs uppercase tracking-wider text-neutral-500">{{ current.category }}</p>
                    <p v-if="current.statement" class="mt-2 max-h-40 overflow-y-auto text-neutral-300">{{ current.statement }}</p>
                    <p v-if="image?.caption" class="mt-2 text-neutral-400">{{ image.caption }}</p>
                </div>

                <div>
                    <p class="mb-2 text-xs uppercase tracking-wider text-neutral-500">{{ isYesNo ? $t('Your answer') : $t('Your score') }}</p>
                    <div v-if="isYesNo" class="grid grid-cols-2 gap-2">
                        <button v-for="[v, label] in [[1, 'Yes (Y)'], [0, 'No (N)']]" :key="v" type="button"
                                class="rounded py-3 font-semibold"
                                :class="current.score.value === v ? 'bg-white text-black' : 'bg-white/10 text-white hover:bg-white/20'"
                                @click="setScore(v)">{{ $t(label) }}</button>
                    </div>
                    <div v-else class="grid grid-cols-5 gap-1.5">
                        <button v-for="v in scale" :key="v" type="button"
                                class="rounded py-2.5 font-semibold tabular-nums"
                                :class="current.score.value === v ? 'bg-white text-black' : 'bg-white/10 text-white hover:bg-white/20'"
                                @click="setScore(v)">{{ v }}</button>
                    </div>
                    <button v-if="current.score.value !== null" type="button" class="mt-2 text-xs text-neutral-500 hover:text-white" @click="update({ value: null })">{{ $t('Clear') }}</button>
                </div>

                <button type="button" class="flex items-center justify-between rounded border px-3 py-2"
                        :class="current.score.flagged ? 'border-amber-300 text-amber-300' : 'border-white/15 text-neutral-300 hover:text-white'"
                        @click="toggleFlag">
                    <span>⚑ {{ current.score.flagged ? $t('Flagged for the chair') : $t('Flag for the chair') }}</span><kbd class="text-xs opacity-60">R</kbd>
                </button>

                <div>
                    <p class="mb-2 flex items-center justify-between text-xs uppercase tracking-wider text-neutral-500">{{ $t('Comment') }} <kbd class="normal-case opacity-60">C</kbd></p>
                    <template v-if="commentOpen">
                        <textarea ref="commentField" v-model="draftComment" rows="5" maxlength="2000"
                                  class="w-full rounded border border-white/20 bg-black/30 p-2 text-neutral-100 focus:border-white focus:outline-none"
                                  @blur="saveComment" />
                        <p class="mt-1 text-xs text-neutral-500">{{ $t('Esc or Ctrl+Enter saves.') }}</p>
                    </template>
                    <button v-else type="button" class="w-full rounded border border-dashed border-white/15 p-2 text-left text-neutral-400 hover:text-white" @click="openComment">
                        {{ current.score.comment || $t('Add a note (only you and the chair see it)') }}
                    </button>
                </div>

                <div class="mt-auto border-t border-white/10 pt-3 text-xs text-neutral-500">
                    <p v-if="round.closesAt">{{ $t('Closes :date', { date: formatDateTime(round.closesAt, { timeZone: round.timezone, withZone: true }) }) }}</p>
                    <button v-if="!conflictOpen" type="button" class="mt-2 hover:text-white" @click="conflictOpen = true">{{ $t('I know who made this — declare a conflict') }}</button>
                    <form v-else class="mt-2 space-y-2" @submit.prevent="declareConflict">
                        <textarea v-model="conflictReason" rows="2" maxlength="500" required :placeholder="$t('Why? (only the organisers see this)')"
                                  class="w-full rounded border border-white/20 bg-black/30 p-2 text-neutral-100" />
                        <div class="flex gap-2">
                            <button type="submit" class="rounded bg-white px-3 py-1 font-medium text-black">{{ $t('Remove from my list') }}</button>
                            <button type="button" class="text-neutral-400" @click="conflictOpen = false">{{ $t('Cancel') }}</button>
                        </div>
                    </form>
                </div>
            </aside>
        </div>

        <!-- Shortcut legend -->
        <div v-if="legendOpen" class="fixed inset-0 z-30 grid place-items-center bg-black/60 p-4" @click.self="legendOpen = false">
            <div class="w-full max-w-md rounded-lg bg-neutral-900 p-6 text-sm text-neutral-200 shadow-2xl" role="dialog" :aria-label="$t('Keyboard shortcuts')">
                <h2 class="mb-4 text-base font-semibold text-white">{{ $t('Keyboard shortcuts') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2">
                    <template v-for="[keys, label] in shortcuts" :key="keys">
                        <dt><kbd class="rounded bg-white/10 px-2 py-0.5 font-mono text-xs">{{ keys }}</kbd></dt>
                        <dd class="text-neutral-400">{{ $t(label) }}</dd>
                    </template>
                </dl>
                <p class="mt-5 text-xs text-neutral-500">{{ $t('Scores save automatically, even offline: they are sent as soon as the connection returns.') }}</p>
            </div>
        </div>

        <p v-if="queue.state.error" class="fixed bottom-4 left-4 z-20 rounded bg-red-900/90 px-3 py-2 text-sm text-white" role="alert" @click="queue.state.error = ''">{{ queue.state.error }}</p>
    </JudgeLayout>
</template>
