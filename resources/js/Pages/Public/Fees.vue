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
        <PageHeader :eyebrow="$page.props.edition?.name" :title="$t('Fees & Deadlines')" :lead="$t('Enter early to pay less. All times are shown in your timezone.')" />

        <div class="container-page space-y-20 py-14 md:py-20">
            <div v-if="intro" class="prose-content max-w-3xl text-lg text-ink/80" v-html="intro" />

            <section class="grid gap-8 lg:grid-cols-12">
                <h2 class="font-serif text-3xl font-medium lg:col-span-3">{{ $t('Timeline') }}</h2>
                <div class="lg:col-span-9">
                    <p v-if="!timeline.length" class="text-muted">{{ $t('Dates will be announced soon.') }}</p>
                    <TimelineTable v-else :timeline="timeline" :timezone="$page.props.edition.timezone" />
                </div>
            </section>

            <!-- FEES SLOT: Phase 10 renders the fee table (per price period and currency) from `fees`. -->
            <section class="grid gap-8 lg:grid-cols-12">
                <h2 class="font-serif text-3xl font-medium lg:col-span-3">{{ $t('Entry fees') }}</h2>
                <p v-if="!fees" class="border-t border-ink pt-6 text-muted lg:col-span-9">
                    {{ $t('Entry fees will be published before entries open.') }}
                </p>
            </section>
        </div>
    </PublicLayout>
</template>
