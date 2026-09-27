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
        <p v-if="label" class="eyebrow" :class="dark ? 'text-white/70' : 'text-accent'">
            {{ label }}
        </p>

        <!-- The ticking numbers are hidden from screen readers; the date below is the accessible version. -->
        <div v-if="!parts.done" class="mt-4 flex" aria-hidden="true">
            <div
                v-for="(unit, index) in units"
                :key="unit.label"
                class="min-w-0 pr-4 sm:pr-8"
                :class="index > 0 ? ['border-l pl-4 sm:pl-8', dark ? 'border-white/20' : 'border-line'] : ''"
            >
                <span class="block font-serif text-4xl leading-none font-medium tabular-nums sm:text-6xl">{{ String(unit.value).padStart(2, '0') }}</span>
                <span class="eyebrow mt-2 block" :class="dark ? 'text-white/60' : 'text-muted'">{{ $t(unit.label) }}</span>
            </div>
        </div>
        <p v-else class="mt-3 font-semibold">{{ $t('Just changed — refresh for the latest.') }}</p>

        <p class="mt-5 text-sm" :class="dark ? 'text-white/80' : 'text-muted'">
            <time :datetime="target" :title="$t('Contest time: :time', { time: editionTime })" class="cursor-help underline decoration-dotted underline-offset-4">
                {{ localTime }}
            </time>
        </p>
    </div>
</template>
