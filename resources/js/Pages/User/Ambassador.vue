<script setup>
import { ref } from 'vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDate } from '@/utils/dates';

// The ambassador's dashboard (Phase 24): their page, sign-ups and paid entries through it.
const props = defineProps({
    page: { type: String, required: true },
    active: { type: Boolean, default: true },
    discount: { type: Number, default: null },
    totals: { type: Object, required: true },
    editions: { type: Array, default: () => [] },
    recent: { type: Array, default: () => [] },
});

const copied = ref(false);
async function copy() {
    try {
        await navigator.clipboard.writeText(props.page);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        copied.value = false;
    }
}
</script>

<template>
    <UserLayout :title="$t('Ambassador')">
        <section class="bg-white p-6 md:p-8">
            <p class="eyebrow text-accent">{{ $t('Your ambassador page') }}</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                <input :value="page" readonly class="min-w-0 flex-1 border border-line bg-paper px-4 py-3 font-mono text-sm" :aria-label="$t('Your ambassador page')" @focus="$event.target.select()" />
                <button type="button" class="btn bg-ink text-white hover:bg-accent" @click="copy">{{ copied ? $t('Copied') : $t('Copy link') }}</button>
                <a :href="page" target="_blank" rel="noopener" class="btn border border-line hover:border-ink">{{ $t('Open') }}</a>
            </div>
            <p class="mt-3 text-sm text-muted">
                <template v-if="!active">{{ $t('Your page is paused at the moment.') }}</template>
                <template v-else-if="discount">{{ $t('People who sign up through it get :discount% off their first entries.', { discount }) }}</template>
                <template v-else>{{ $t('Sign-ups through your page are counted here.') }}</template>
            </p>
        </section>

        <dl class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="bg-white p-5"><dt class="eyebrow text-muted">{{ $t('Sign-ups') }}</dt><dd class="mt-1 font-serif text-4xl tabular-nums">{{ totals.registrations }}</dd></div>
            <div class="bg-white p-5"><dt class="eyebrow text-muted">{{ $t('Paying entrants') }}</dt><dd class="mt-1 font-serif text-4xl tabular-nums">{{ totals.paying }}</dd></div>
            <div class="bg-white p-5"><dt class="eyebrow text-muted">{{ $t('Paid entries') }}</dt><dd class="mt-1 font-serif text-4xl tabular-nums">{{ totals.paidEntries }}</dd></div>
        </dl>

        <div class="mt-8 grid gap-8 lg:grid-cols-2">
            <section>
                <h2 class="font-serif text-2xl">{{ $t('By edition') }}</h2>
                <table v-if="editions.length" class="mt-4 w-full bg-white text-sm">
                    <thead><tr class="border-b border-line text-left text-xs tracking-[0.12em] text-muted uppercase"><th class="px-4 py-2">{{ $t('Edition') }}</th><th class="px-4 py-2 text-right">{{ $t('Sign-ups') }}</th><th class="px-4 py-2 text-right">{{ $t('Paying') }}</th></tr></thead>
                    <tbody>
                        <tr v-for="row in editions" :key="row.edition" class="border-b border-line last:border-0">
                            <td class="px-4 py-2">{{ row.edition }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ row.registrations }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ row.paying }}</td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="mt-2 text-muted">{{ $t('No sign-ups yet.') }}</p>
            </section>
            <section>
                <h2 class="font-serif text-2xl">{{ $t('Latest sign-ups') }}</h2>
                <ul v-if="recent.length" class="mt-4 divide-y divide-line bg-white text-sm">
                    <li v-for="(row, i) in recent" :key="i" class="flex justify-between px-4 py-2">
                        <span>{{ formatDate(row.date) }}</span>
                        <span :class="row.paid ? 'text-green-800' : 'text-muted'">{{ row.paid ? $t('Paid') : $t('Signed up') }}</span>
                    </li>
                </ul>
                <p v-else class="mt-2 text-muted">{{ $t('Share your page to get started.') }}</p>
            </section>
        </div>
    </UserLayout>
</template>
