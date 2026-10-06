<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AwardBadge from '@/Components/Gallery/AwardBadge.vue';
import GalleryPhoto from '@/Components/Gallery/GalleryPhoto.vue';

// Full-screen viewer for a list of gallery entries (or the images of one entry).
// Keyboard: ← → to move, Esc to close; focus stays inside while open and returns
// to the photo that opened it.
const props = defineProps({
    items: { type: Array, required: true }, // [{ photo, title, entry?, caption? }]
    modelValue: { type: Number, default: null }, // open index, null = closed
});
const emit = defineEmits(['update:modelValue']);

const dialog = ref(null);
const closeButton = ref(null);
let opener = null;

const index = computed(() => props.modelValue);
const current = computed(() => (index.value === null ? null : props.items[index.value]));

function close() {
    emit('update:modelValue', null);
}

function go(step) {
    if (index.value === null || props.items.length < 2) return;
    emit('update:modelValue', (index.value + step + props.items.length) % props.items.length);
}

function onKey(event) {
    if (event.key === 'Escape') close();
    else if (event.key === 'ArrowRight') go(1);
    else if (event.key === 'ArrowLeft') go(-1);
    else if (event.key === 'Tab') trapFocus(event);
}

function trapFocus(event) {
    const focusable = [...dialog.value.querySelectorAll('a[href], button:not([disabled])')];
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        last.focus();
        event.preventDefault();
    } else if (!event.shiftKey && document.activeElement === last) {
        first.focus();
        event.preventDefault();
    }
}

// Swipe left/right on touch screens.
let touchX = null;
const onTouchStart = (event) => (touchX = event.changedTouches[0].clientX);
function onTouchEnd(event) {
    if (touchX === null) return;
    const dx = event.changedTouches[0].clientX - touchX;
    if (Math.abs(dx) > 50) go(dx < 0 ? 1 : -1);
    touchX = null;
}

watch(index, async (value, previous) => {
    if (value !== null && previous === null) {
        opener = document.activeElement;
        document.documentElement.classList.add('overflow-hidden');
        document.addEventListener('keydown', onKey);
        await nextTick();
        closeButton.value?.focus();
    } else if (value === null && previous !== null) {
        document.documentElement.classList.remove('overflow-hidden');
        document.removeEventListener('keydown', onKey);
        opener?.focus?.();
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    document.documentElement.classList.remove('overflow-hidden');
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="current"
            ref="dialog"
            class="fixed inset-0 z-[90] flex flex-col bg-[#0b0b0b] text-white"
            role="dialog"
            aria-modal="true"
            :aria-label="current.title"
            @touchstart.passive="onTouchStart"
            @touchend.passive="onTouchEnd"
        >
            <div class="flex items-center justify-between gap-4 px-4 py-3 text-sm text-white/70 sm:px-6">
                <span class="tabular-nums">{{ index + 1 }} / {{ items.length }}</span>
                <button ref="closeButton" type="button" class="rounded-full p-2 hover:bg-white/10 hover:text-white" :aria-label="$t('Close')" @click="close">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <div class="relative flex min-h-0 flex-1 items-center justify-center px-2 sm:px-16">
                <GalleryPhoto :key="current.photo.src" :photo="current.photo" sizes="100vw" eager img-class="max-h-full max-w-full object-contain" />

                <template v-if="items.length > 1">
                    <button type="button" class="absolute top-1/2 left-2 hidden -translate-y-1/2 rounded-full bg-black/40 p-3 hover:bg-black/70 sm:block" :aria-label="$t('Previous')" @click="go(-1)">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                    </button>
                    <button type="button" class="absolute top-1/2 right-2 hidden -translate-y-1/2 rounded-full bg-black/40 p-3 hover:bg-black/70 sm:block" :aria-label="$t('Next')" @click="go(1)">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                    </button>
                </template>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-2 px-4 py-4 sm:px-6">
                <div class="min-w-0">
                    <AwardBadge v-if="current.entry" :entry="current.entry" light class="-ml-2" />
                    <p class="mt-1 font-serif text-xl leading-snug sm:text-2xl">{{ current.title }}</p>
                    <p v-if="current.caption" class="mt-1 max-w-3xl text-sm text-white/70">{{ current.caption }}</p>
                    <p v-if="current.entry" class="mt-1 text-sm text-white/70">
                        {{ current.entry.photographer ? current.entry.photographer.name : $t('Name not shown') }}<template v-if="current.entry.photographer?.country"> · {{ current.entry.photographer.country }}</template>
                        · {{ current.entry.category.name }}
                    </p>
                </div>
                <Link v-if="current.entry" :href="current.entry.url" class="eyebrow shrink-0 border-b border-white/60 pb-1 hover:border-white" @click="close">
                    {{ $t('View entry') }} &rarr;
                </Link>
            </div>
        </div>
    </Teleport>
</template>
