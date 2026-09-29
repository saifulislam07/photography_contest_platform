<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import SponsorStrip from '@/Components/Site/SponsorStrip.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDate } from '@/utils/dates';

// Results per edition (Phase 18). Unpublished editions carry no result data at all.
defineProps({ editions: { type: Array, required: true } });

const stageTone = {
    winner: 'bg-accent text-white',
    honorable_mention: 'bg-emerald-700 text-white',
    finalist: 'bg-amber-100 text-amber-900',
    shortlisted: 'bg-violet-100 text-violet-900',
    longlisted: 'bg-blue-100 text-blue-900',
    not_selected: 'bg-stone text-muted',
    not_eligible: 'bg-stone text-muted',
};
const payoutTone = {
    awaiting_details: 'text-amber-800',
    details_received: 'text-blue-800',
    processing: 'text-violet-800',
    paid: 'text-emerald-800',
    failed: 'text-red-800',
};

const copied = ref(null);

function shareText(entry, edition) {
    const award = entry.awards?.[0]?.title;
    return award
        ? `My photograph “${entry.title ?? ''}” won ${award} at ${edition.name}.`
        : `My photograph “${entry.title ?? ''}” was ${entry.result.label.toLowerCase()} at ${edition.name}.`;
}

function shareLinks(entry, edition) {
    const url = entry.certificate?.verify ?? window.location.origin;
    const text = shareText(entry, edition);
    const u = encodeURIComponent(url);
    const t = encodeURIComponent(text);

    return [
        { label: 'Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${u}` },
        { label: 'X', href: `https://twitter.com/intent/tweet?text=${t}&url=${u}` },
        { label: 'LinkedIn', href: `https://www.linkedin.com/sharing/share-offsite/?url=${u}` },
        { label: 'WhatsApp', href: `https://wa.me/?text=${t}%20${u}` },
    ];
}

async function copy(entry, edition) {
    try {
        await navigator.clipboard.writeText(`${shareText(entry, edition)} ${entry.certificate?.verify ?? ''}`.trim());
        copied.value = entry.id;
        setTimeout(() => (copied.value = null), 2000);
    } catch {
        // clipboard unavailable: nothing to do
    }
}

const shareable = (entry) => entry.result && ['winner', 'honorable_mention', 'finalist', 'shortlisted', 'longlisted'].includes(entry.result.stage);
</script>

<template>
    <UserLayout :title="$t('Results')">
        <div v-if="!editions.length" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('No results yet') }}</p>
            <p class="mt-2 text-muted">{{ $t('Once you have entered and the jury has decided, your results appear here.') }}</p>
            <Link :href="route('account.entries.index')" class="mt-5 inline-block font-medium underline underline-offset-4 hover:text-accent">{{ $t('My Entries') }}</Link>
        </div>

        <section v-for="edition in editions" :key="edition.name" class="mb-10">
            <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2 border-b border-line pb-2">
                <h2 class="font-serif text-2xl">{{ edition.name }}</h2>
                <p v-if="edition.published" class="text-sm text-muted">{{ $t('Published :date', { date: formatDate(edition.publishedAt, { timeZone: edition.timezone }) }) }}</p>
            </div>

            <div v-if="!edition.published" class="mb-4 border-l-2 border-ink bg-white px-4 py-3 text-sm">
                <p class="font-medium">{{ $t('The jury is at work.') }}</p>
                <p class="text-muted">
                    <template v-if="edition.expectedAt">{{ $t('Results will be announced on :date.', { date: formatDate(edition.expectedAt, { timeZone: edition.timezone }) }) }}</template>
                    <template v-else>{{ $t('We will email you as soon as the results are published.') }}</template>
                </p>
            </div>

            <div class="space-y-3">
                <article v-for="entry in edition.entries" :key="entry.id" class="flex gap-4 bg-white p-4">
                    <div class="size-24 shrink-0 bg-stone sm:size-28">
                        <img v-if="entry.thumb" :src="entry.thumb" :alt="entry.title ?? ''" class="size-full object-cover" loading="lazy" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span v-if="entry.result" class="px-2 py-0.5 font-medium" :class="stageTone[entry.result.stage]">{{ entry.result.label }}</span>
                            <span class="font-mono text-muted">{{ entry.code }}</span>
                            <span v-if="entry.result?.score !== null && entry.result?.score !== undefined" class="text-muted">· {{ $t('score :score', { score: entry.result.score }) }}</span>
                        </div>
                        <h3 class="mt-1.5 truncate font-serif text-lg">{{ entry.title || $t('Untitled') }}</h3>
                        <p class="text-sm text-muted">{{ entry.category }}</p>

                        <div v-for="award in entry.awards ?? []" :key="award.title" class="mt-3 border-l-2 border-accent bg-accent/5 px-3 py-2">
                            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 font-medium">
                                {{ award.title }}
                                <a v-if="award.sponsor" :href="award.sponsor.url" target="_blank" rel="noopener sponsored" class="inline-flex items-center gap-1.5 text-xs font-normal text-muted hover:text-ink">
                                    {{ $t('sponsored by') }}
                                    <img v-if="award.sponsor.logo" :src="award.sponsor.logo" :alt="award.sponsor.name" class="h-4 w-auto max-w-20 object-contain" />
                                    <span v-else>{{ award.sponsor.name }}</span>
                                </a>
                            </p>
                            <p v-if="award.citation" class="mt-1 font-serif text-[15px] italic leading-relaxed">“{{ award.citation }}”</p>
                            <p v-if="award.payout" class="mt-2 text-sm">
                                {{ $t('Prize money') }}: <strong>{{ award.payout.amount }}</strong> ·
                                <span :class="payoutTone[award.payout.status]">{{ award.payout.statusLabel }}</span>
                                <Link :href="award.payout.url" class="ml-2 font-medium underline underline-offset-4 hover:text-accent">
                                    {{ award.payout.status === 'awaiting_details' ? $t('Enter payment details') : $t('Details') }}
                                </Link>
                            </p>
                        </div>

                        <div v-if="edition.published" class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                            <a v-if="entry.certificate" :href="entry.certificate.download" class="font-medium underline underline-offset-4 hover:text-accent">{{ $t('Download certificate') }}</a>
                            <template v-if="shareable(entry)">
                                <span class="text-muted">{{ $t('Share') }}:</span>
                                <a v-for="link in shareLinks(entry, edition)" :key="link.label" :href="link.href" target="_blank" rel="noopener" class="hover:text-accent">{{ link.label }}</a>
                                <button type="button" class="hover:text-accent" @click="copy(entry, edition)">{{ copied === entry.id ? $t('Copied') : $t('Copy text') }}</button>
                            </template>
                        </div>
                    </div>
                </article>
            </div>
        </section>

        <div v-if="editions.some((e) => e.published)" class="mt-10 border-t border-line pt-6">
            <SponsorStrip placement="results_page" variant="compact" :title="$t('The awards are supported by')" />
        </div>
    </UserLayout>
</template>
