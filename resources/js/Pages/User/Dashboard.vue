<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Countdown from '@/Components/Site/Countdown.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDateTime } from '@/utils/dates';

defineProps({
    countdown: { type: Object, default: null },
    deadlines: { type: Array, required: true },
    entryCounts: { type: Object, required: true },
    emailVerified: { type: Boolean, required: true },
    profileCompleteness: { type: Number, required: true },
});

const page = usePage();
const edition = computed(() => page.props.edition);
const resend = useForm({});

// Dashboard call-to-action per phase.
const cta = computed(() => {
    const phase = edition.value?.phase ?? 'draft';
    if (['early_bird', 'regular', 'late'].includes(phase)) return { label: 'Create an entry', href: route('account.entries.create') };
    if (['closed', 'judging'].includes(phase)) return { label: 'View my entries', href: route('account.entries.index') };
    if (['results', 'archived'].includes(phase)) return { label: 'See my results', href: route('account.section', 'results') };
    return { label: 'Complete your profile', href: route('account.profile') };
});

const stats = computed(() => [
    { key: 'draft', label: 'Drafts' },
    { key: 'unpaid', label: 'Awaiting payment' },
    { key: 'submitted', label: 'Submitted' },
]);
</script>

<template>
    <UserLayout :title="$t('Welcome, :name', { name: $page.props.auth.user.name })">
        <div class="space-y-6">
            <div v-if="!emailVerified" class="rounded-xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-900" role="alert">
                <p class="font-semibold">{{ $t('Please verify your email address') }}</p>
                <p class="mt-1">{{ $t('You need a verified email before you can create entries. Check your inbox for the link.') }}</p>
                <button type="button" class="mt-3 underline" :disabled="resend.processing" @click="resend.post(route('verification.send'))">
                    {{ $t('Resend verification email') }}
                </button>
            </div>

            <section class="rounded-xl bg-ink p-6 text-white md:p-8">
                <template v-if="edition">
                    <p class="text-sm tracking-wide text-white/70 uppercase">{{ edition.name }}</p>
                    <p class="mt-1 font-serif text-2xl font-bold md:text-3xl">{{ edition.phaseLabel }}</p>
                </template>
                <p v-else class="font-serif text-2xl font-bold">{{ $t('The next edition will be announced soon.') }}</p>

                <div v-if="countdown" class="mt-6">
                    <Countdown :target="countdown.target" :timezone="edition.timezone" :label="countdown.label" dark />
                </div>

                <Link :href="cta.href" class="mt-6 inline-block rounded-md bg-accent px-5 py-3 font-semibold text-white hover:bg-accent-dark">
                    {{ $t(cta.label) }}
                </Link>
            </section>

            <section class="grid grid-cols-3 gap-3 sm:gap-4" :aria-label="$t('My entries')">
                <Link
                    v-for="stat in stats"
                    :key="stat.key"
                    :href="stat.key === 'unpaid' ? route('account.cart') : route('account.entries.index')"
                    class="rounded-xl border border-line bg-white p-3 transition hover:border-ink sm:p-5"
                >
                    <p class="text-xs text-muted sm:text-sm">{{ $t(stat.label) }}</p>
                    <p class="mt-1 font-serif text-3xl font-bold">{{ entryCounts[stat.key] }}</p>
                </Link>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="font-semibold">{{ $t('Key dates') }}</h2>
                    <p v-if="!deadlines.length" class="mt-3 text-sm text-muted">{{ $t('Dates will be announced soon.') }}</p>
                    <ul v-else class="mt-3 divide-y divide-line text-sm">
                        <li v-for="row in deadlines" :key="row.phase" class="flex justify-between gap-4 py-2">
                            <span :class="row.current ? 'font-semibold text-accent' : ''">
                                {{ row.label }}<template v-if="row.current"> · {{ $t('now') }}</template>
                            </span>
                            <time :datetime="row.current ? row.endsAt : row.startsAt" class="text-right text-muted">
                                <template v-if="row.current && row.endsAt">{{ $t('until :date', { date: formatDateTime(row.endsAt) }) }}</template>
                                <template v-else-if="!row.current">{{ formatDateTime(row.startsAt) }}</template>
                            </time>
                        </li>
                    </ul>
                </section>

                <section class="rounded-xl border border-line bg-white p-5">
                    <h2 class="font-semibold">{{ $t('Your profile') }}</h2>
                    <div class="mt-3 flex items-center gap-3">
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100" role="progressbar" :aria-valuenow="profileCompleteness" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-full rounded-full bg-accent" :style="{ width: `${profileCompleteness}%` }" />
                        </div>
                        <span class="text-sm font-semibold">{{ profileCompleteness }}%</span>
                    </div>
                    <p class="mt-3 text-sm text-muted">{{ $t('A complete profile is shown with your work if you win.') }}</p>
                    <Link :href="route('account.profile')" class="mt-3 inline-block text-sm font-medium text-accent underline">{{ $t('Edit profile') }}</Link>
                </section>
            </div>
        </div>
    </UserLayout>
</template>
