<script setup>
import PageHeader from '@/Components/Site/PageHeader.vue';
import TimelineTable from '@/Components/Site/TimelineTable.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    intro: { type: String, default: null },
    timeline: { type: Array, required: true },
    fees: { type: Object, default: null }, // Phase 10
});
</script>

<template>
    <PublicLayout>
        <PageHeader :title="$t('Fees & Deadlines')" :lead="$t('Enter early to pay less. All times are shown in your timezone.')" />

        <div class="mx-auto max-w-5xl space-y-12 px-4 py-12 md:px-8">
            <div v-if="intro" class="prose-content" v-html="intro" />

            <section>
                <h2 class="font-serif text-2xl font-bold">{{ $t('Timeline') }}</h2>
                <p v-if="!timeline.length" class="mt-4 text-muted">{{ $t('Dates will be announced soon.') }}</p>
                <TimelineTable v-else class="mt-4" :timeline="timeline" :timezone="$page.props.edition.timezone" />
            </section>

            <!-- FEES SLOT: Phase 10 renders the fee table (per price period and currency) from `fees`. -->
            <section>
                <h2 class="font-serif text-2xl font-bold">{{ $t('Entry fees') }}</h2>
                <p v-if="!fees" class="mt-4 rounded-xl border border-dashed border-line bg-white p-6 text-muted">
                    {{ $t('Entry fees will be published before entries open.') }}
                </p>
            </section>
        </div>
    </PublicLayout>
</template>
