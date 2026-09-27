<script setup>
import PageHeader from '@/Components/Site/PageHeader.vue';
import TimelineTable from '@/Components/Site/TimelineTable.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { formatDate } from '@/utils/dates';

defineProps({
    intro: { type: String, default: null },
    timeline: { type: Array, required: true },
    fees: { type: Array, default: null },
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

            <section class="grid gap-8 lg:grid-cols-12">
                <h2 class="font-serif text-3xl font-medium lg:col-span-3">{{ $t('Entry fees') }}</h2>
                <p v-if="!fees" class="border-t border-ink pt-6 text-muted lg:col-span-9">
                    {{ $t('Entry fees will be published before entries open.') }}
                </p>
                <div v-else class="border-t border-ink lg:col-span-9">
                    <article v-for="row in fees" :key="row.phase" class="grid gap-4 border-b border-line py-6 md:grid-cols-[14rem_1fr]">
                        <div>
                            <h3 class="font-serif text-2xl">{{ row.label }}</h3>
                            <p v-if="row.startsAt" class="mt-1 text-sm text-muted">
                                <time :datetime="row.startsAt">{{ formatDate(row.startsAt) }}</time>
                                <template v-if="row.endsAt"> – <time :datetime="row.endsAt">{{ formatDate(row.endsAt) }}</time></template>
                            </p>
                        </div>
                        <dl class="space-y-4">
                            <div v-for="tier in row.tiers" :key="tier.category ?? 'default'">
                                <dt class="eyebrow text-muted">{{ tier.category ?? $t('All categories') }}</dt>
                                <dd v-for="(text, currency) in tier.prices" :key="currency" class="mt-1">
                                    <span class="mr-2 inline-block w-10 font-mono text-xs text-muted">{{ currency }}</span>{{ text }}
                                </dd>
                            </div>
                        </dl>
                    </article>
                    <p class="pt-4 text-sm text-muted">{{ $t('Entrants from Bangladesh pay in BDT; everyone else pays in USD.') }}</p>
                </div>
            </section>
        </div>
    </PublicLayout>
</template>
