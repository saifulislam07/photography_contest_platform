<script setup>
import SectionHeading from '@/Components/Site/SectionHeading.vue';
import TimelineTable from '@/Components/Site/TimelineTable.vue';

defineProps({ timeline: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="timeline.some((row) => row.acceptsSubmissions)" class="bg-white py-16 md:py-24">
        <div class="mx-auto max-w-7xl px-4 md:px-8">
            <SectionHeading :title="$t('Fees & deadlines')" :eyebrow="$t('Enter early, pay less')" :link-href="route('fees')" :link-label="$t('Full details')" />
            <!-- Phase 10 adds the fee amounts per price period. -->
            <TimelineTable :timeline="timeline" :timezone="$page.props.edition.timezone" only-entry-phases />
        </div>
    </section>
</template>
