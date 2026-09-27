<script setup>
import SectionHeading from '@/Components/Site/SectionHeading.vue';
import TimelineTable from '@/Components/Site/TimelineTable.vue';

defineProps({ timeline: { type: Array, default: () => [] } });
</script>

<template>
    <section v-if="timeline.some((row) => row.acceptsSubmissions)" class="border-y border-line bg-white py-20 md:py-32">
        <div class="container-page">
            <SectionHeading :title="$t('Fees & deadlines')" :eyebrow="$t('Enter early, pay less')" :link-href="route('fees')" :link-label="$t('Full details')" />
            <!-- Phase 10 adds the fee amounts per price period. -->
            <TimelineTable :timeline="timeline" :timezone="$page.props.edition.timezone" only-entry-phases />
        </div>
    </section>
</template>
