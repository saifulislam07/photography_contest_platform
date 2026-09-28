<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

// Thumbnail grid that renders only the rows on screen, so 800+ entries stay smooth.
const props = defineProps({
    items: { type: Array, required: true }, // viewer items (id, code, images, score)
    currentId: { type: Number, default: null },
    tile: { type: Number, default: 168 }, // px, square
    gap: { type: Number, default: 8 },
});
const emit = defineEmits(['open']);

const scroller = ref(null);
const width = ref(0);
const height = ref(0);
const scrollTop = ref(0);

const columns = computed(() => Math.max(1, Math.floor((width.value + props.gap) / (props.tile + props.gap))));
const rowHeight = computed(() => props.tile + props.gap);
const rows = computed(() => Math.ceil(props.items.length / columns.value));
const firstRow = computed(() => Math.max(0, Math.floor(scrollTop.value / rowHeight.value) - 2));
const lastRow = computed(() => Math.min(rows.value, Math.ceil((scrollTop.value + height.value) / rowHeight.value) + 2));
const visible = computed(() =>
    props.items.slice(firstRow.value * columns.value, lastRow.value * columns.value).map((item, i) => {
        const index = firstRow.value * columns.value + i;
        return { item, index, top: Math.floor(index / columns.value) * rowHeight.value, left: (index % columns.value) * (props.tile + props.gap) };
    }),
);

function measure() {
    if (!scroller.value) return;
    width.value = scroller.value.clientWidth;
    height.value = scroller.value.clientHeight;
}

function scrollToCurrent() {
    const index = props.items.findIndex((item) => item.id === props.currentId);
    if (index < 0 || !scroller.value) return;
    const top = Math.floor(index / columns.value) * rowHeight.value;
    if (top < scroller.value.scrollTop || top > scroller.value.scrollTop + height.value - rowHeight.value) {
        scroller.value.scrollTop = Math.max(0, top - height.value / 3);
    }
}

let observer;
onMounted(() => {
    measure();
    observer = new ResizeObserver(measure);
    observer.observe(scroller.value);
    nextTick(scrollToCurrent);
});
onBeforeUnmount(() => observer?.disconnect());
watch(() => props.currentId, () => nextTick(scrollToCurrent));
</script>

<template>
    <div ref="scroller" class="h-full overflow-y-auto" @scroll="scrollTop = $event.target.scrollTop">
        <div class="relative mx-auto" :style="{ height: rows * rowHeight + 'px', width: columns * (tile + gap) - gap + 'px' }">
            <button
                v-for="{ item, top, left } in visible"
                :key="item.id"
                type="button"
                class="absolute overflow-hidden bg-black/30 outline-none ring-offset-2 ring-offset-judge-bg focus-visible:ring-2 focus-visible:ring-white"
                :class="item.id === currentId ? 'ring-2 ring-white' : ''"
                :style="{ top: top + 'px', left: left + 'px', width: tile + 'px', height: tile + 'px' }"
                :aria-label="item.code"
                @click="emit('open', item.id)"
            >
                <img v-if="item.images[0]?.thumb" :src="item.images[0].thumb" alt="" loading="lazy" decoding="async" class="size-full object-cover" />
                <span class="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-black/80 to-transparent px-2 pt-4 pb-1 text-[11px] text-neutral-200">
                    <span class="font-mono">{{ item.code }}</span>
                    <span class="flex items-center gap-1">
                        <span v-if="item.score?.flagged" class="text-amber-300" :title="$t('Flagged')">⚑</span>
                        <span v-if="item.score?.value !== null && item.score?.value !== undefined" class="rounded bg-white px-1.5 font-semibold text-black">{{ item.score.value }}</span>
                    </span>
                </span>
                <span v-if="item.isSeries" class="absolute top-1 left-1 rounded bg-black/60 px-1.5 text-[10px] text-neutral-200">{{ item.images.length }}</span>
            </button>
        </div>
    </div>
</template>
