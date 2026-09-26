<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { formatDateTime, remaining, visitorTimeZone } from '@/utils/dates';

// Live countdown shown in the visitor's timezone; the edition's own timezone is in the tooltip.
const props = defineProps({
    target: { type: String, required: true }, // ISO UTC
    timezone: { type: String, required: true }, // edition IANA zone
    label: { type: String, default: '' },
    dark: { type: Boolean, default: false },
});

const now = ref(Date.now());
let timer = null;

onMounted(() => {
    timer = setInterval(() => (now.value = Date.now()), 1000);
});
onBeforeUnmount(() => clearInterval(timer));

const parts = computed(() => remaining(props.target, now.value));
const localTime = computed(() => formatDateTime(props.target, { timeZone: visitorTimeZone, withZone: true }));
const editionTime = computed(() => formatDateTime(props.target, { timeZone: props.timezone, withZone: true }));
const units = computed(() => [
    { value: parts.value.days, label: 'days' },
    { value: parts.value.hours, label: 'hours' },
    { value: parts.value.minutes, label: 'minutes' },
    { value: parts.value.seconds, label: 'seconds' },
]);
</script>

<template>
    <div>
        <p v-if="label" class="text-sm font-medium tracking-wide uppercase" :class="dark ? 'text-white/70' : 'text-muted'">
            {{ label }}
        </p>

        <!-- The ticking numbers are hidden from screen readers; the date below is the accessible version. -->
        <div v-if="!parts.done" class="mt-3 flex gap-3 sm:gap-4" aria-hidden="true">
            <div
                v-for="unit in units"
                :key="unit.label"
                class="min-w-16 rounded-lg px-3 py-2 text-center sm:min-w-20"
                :class="dark ? 'bg-white/10' : 'border border-line bg-white'"
            >
                <span class="block font-serif text-3xl font-bold tabular-nums sm:text-4xl">{{ String(unit.value).padStart(2, '0') }}</span>
                <span class="text-xs" :class="dark ? 'text-white/70' : 'text-muted'">{{ $t(unit.label) }}</span>
            </div>
        </div>
        <p v-else class="mt-3 font-semibold">{{ $t('Just changed — refresh for the latest.') }}</p>

        <p class="mt-3 text-sm" :class="dark ? 'text-white/80' : 'text-muted'">
            <time :datetime="target" :title="$t('Contest time: :time', { time: editionTime })" class="cursor-help underline decoration-dotted underline-offset-4">
                {{ localTime }}
            </time>
        </p>
    </div>
</template>
