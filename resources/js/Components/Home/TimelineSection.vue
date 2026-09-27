<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Countdown from '@/Components/Site/Countdown.vue';
import SectionHeading from '@/Components/Site/SectionHeading.vue';
import TimelineTable from '@/Components/Site/TimelineTable.vue';

const props = defineProps({ timeline: { type: Array, default: () => [] } });
const page = usePage();
const results = computed(() => props.timeline.find((row) => row.phase === 'results'));
const resultsInFuture = computed(() => results.value && new Date(results.value.startsAt) > new Date());
</script>

<template>
    <section v-if="timeline.length" class="container-page py-20 md:py-32">
        <SectionHeading :title="$t('Road to the results')" :eyebrow="$t('Timeline')" />
        <div v-if="resultsInFuture" class="mb-14">
            <Countdown :target="results.startsAt" :timezone="page.props.edition.timezone" :label="$t('Results announced in')" />
        </div>
        <TimelineTable :timeline="timeline" :timezone="page.props.edition.timezone" />
    </section>
</template>
