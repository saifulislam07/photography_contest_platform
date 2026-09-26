<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Countdown from '@/Components/Site/Countdown.vue';
import TimelineTable from '@/Components/Site/TimelineTable.vue';

const props = defineProps({ timeline: { type: Array, default: () => [] } });
const page = usePage();
const results = computed(() => props.timeline.find((row) => row.phase === 'results'));
const resultsInFuture = computed(() => results.value && new Date(results.value.startsAt) > new Date());
</script>

<template>
    <section v-if="timeline.length" class="mx-auto max-w-7xl px-4 py-16 md:px-8 md:py-24">
        <h2 class="font-serif text-3xl font-bold md:text-4xl">{{ $t('Road to the results') }}</h2>
        <div v-if="resultsInFuture" class="mt-8">
            <Countdown :target="results.startsAt" :timezone="page.props.edition.timezone" :label="$t('Results announced in')" />
        </div>
        <div class="mt-10">
            <TimelineTable :timeline="timeline" :timezone="page.props.edition.timezone" />
        </div>
    </section>
</template>
