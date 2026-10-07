<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import CookieBanner from '@/Components/CookieBanner.vue';
import ImpersonationBanner from '@/Components/ImpersonationBanner.vue';
import SiteBanner from '@/Components/SiteBanner.vue';
import Seo from '@/Components/Seo.vue';
import StatusMessage from '@/Components/StatusMessage.vue';

defineProps({ title: { type: String, default: '' } });

const page = usePage();
const moreOpen = ref(false);
const stopListening = router.on('navigate', () => (moreOpen.value = false));
onBeforeUnmount(stopListening);

// icon: SVG path (24x24, stroke)
const items = [
    { label: 'Dashboard', route: 'account.dashboard', icon: 'M3 12l9-8 9 8M5 10v10h14V10', primary: true },
    { label: 'My Entries', route: 'account.entries.index', match: 'account.entries.*', icon: 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5', primary: true },
    { label: 'Cart', route: 'account.cart', icon: 'M3 4h2l2 12h11l2-8H6M9 20h.01M17 20h.01', primary: true },
    { label: 'Payments', route: 'account.payments', match: ['account.payments', 'account.orders.*'], icon: 'M3 7h18v10H3zM3 11h18' },
    { label: 'Results', route: 'account.results', match: ['account.results', 'account.payouts.*'], icon: 'M8 21h8M12 17v4M7 4h10v5a5 5 0 01-10 0z' },
    { label: 'Certificates', route: 'account.certificates', icon: 'M6 3h12v18l-6-4-6 4z' },
    { label: 'Share cards', route: 'account.share-cards', icon: 'M4 4h16v16H4zM8 15l3-3 2 2 3-3M8 8h.01' },
    { label: 'Invite friends', route: 'account.referrals', icon: 'M16 11a4 4 0 10-8 0M4 20a8 8 0 0116 0M19 8v6M16 11h6' },
    ...(page.props.auth.isAmbassador ? [{ label: 'Ambassador', route: 'account.ambassador', icon: 'M12 3l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.4 6.8 19.1l1-5.8L3.5 9.2l5.9-.9z' }] : []),
    { label: 'Profile', route: 'account.profile', icon: 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0', primary: true },
    { label: 'Settings', route: 'account.settings', icon: 'M12 15a3 3 0 100-6 3 3 0 000 6zM19 12a7 7 0 01-.1 1.2l2 1.6-2 3.4-2.4-1a7 7 0 01-2 1.2L14 21h-4l-.5-2.6a7 7 0 01-2-1.2l-2.4 1-2-3.4 2-1.6A7 7 0 015 12' },
];

// Fortify and our controllers flash status codes; show them as sentences.
const statusMessages = {
    'profile-information-updated': 'Your account details were saved.',
    'password-updated': 'Your password was changed.',
    'notifications-updated': 'Your email preferences were saved.',
    'verification-submitted': 'Thank you — we received your files and will review them.',
    'appeal-submitted': 'Your appeal was sent. We will email you the decision.',
    'payout-details-saved': 'Thank you — your payment details are saved. We will email you when the prize is paid.',
    'export-requested': 'We are preparing your data and will email you when it is ready.',
    'deletion-scheduled': 'Your account is scheduled for deletion. We emailed you the details.',
    'deletion-cancelled': 'The deletion was cancelled. Your account stays.',
    'two-factor-authentication-disabled': 'Two-factor authentication is now off.',
    'verification-link-sent': 'A new verification link has been sent to your email address.',
    'entry-saved': 'Your entry was saved.',
    'entry-deleted': 'The draft was deleted.',
    'entry-added-to-cart': 'The entry is in your cart.',
    'entry-removed-from-cart': 'The entry was moved back to your drafts.',
    'coupon-applied': 'The coupon was applied.',
    'coupon-removed': 'The coupon was removed.',
    'order-cancelled': 'The payment was cancelled. Your entries are back in the cart.',
    'payment-unknown': 'We could not match that payment. If money was taken, contact us with your order number.',
};
const flash = computed(() => {
    const status = page.props.flash.status;
    return status ? (statusMessages[status] ?? status) : '';
});

const href = (item) => (item.params ? route(item.route, item.params) : route(item.route));
const isActive = (item) => {
    if (item.params) return route().current(item.route, item.params);
    return [item.match ?? item.route].flat().some((pattern) => route().current(pattern));
};
const primary = items.filter((item) => item.primary);
const secondary = items.filter((item) => !item.primary);
const moreActive = computed(() => secondary.some(isActive));
</script>

<template>
    <Seo />
    <ImpersonationBanner />
    <SiteBanner />
    <CookieBanner />
    <a href="#main" class="sr-only z-50 rounded bg-ink px-4 py-2 text-white focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
        {{ $t('Skip to content') }}
    </a>

    <div class="flex min-h-screen flex-col pb-20 md:pb-0">
        <header class="border-b border-line bg-white">
            <slot name="header">
                <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 md:px-8">
                    <Link :href="route('home')" class="min-w-0 truncate font-serif text-base font-bold sm:text-lg">{{ page.props.app.name }}</Link>
                    <div class="flex shrink-0 items-center gap-4 text-sm">
                        <span class="hidden text-muted sm:inline">{{ page.props.auth.user?.name }}</span>
                        <a v-if="page.props.auth.isStaff" :href="route('admin.dashboard')" class="hover:text-accent">{{ $t('Admin') }}</a>
                        <Link :href="route('logout')" method="post" as="button" class="hover:text-accent">{{ $t('Log out') }}</Link>
                    </div>
                </div>
            </slot>
        </header>

        <div class="mx-auto flex w-full max-w-7xl flex-1 gap-8 px-4 py-6 md:px-8 md:py-10">
            <!-- Desktop sidebar -->
            <nav class="hidden w-56 shrink-0 md:block" :aria-label="$t('My account')">
                <ul class="space-y-1">
                    <li v-for="item in items" :key="item.label">
                        <Link
                            :href="href(item)"
                            class="flex items-center gap-3 rounded-md px-3 py-2 text-sm"
                            :class="isActive(item) ? 'bg-ink font-semibold text-white' : 'text-ink hover:bg-white'"
                            :aria-current="isActive(item) ? 'page' : undefined"
                        >
                            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
                            </svg>
                            {{ $t(item.label) }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <main id="main" class="min-w-0 flex-1" tabindex="-1">
                <h1 v-if="title" class="mb-6 font-serif text-3xl font-bold">{{ title }}</h1>
                <StatusMessage :message="flash ? $t(flash) : ''" />
                <slot />
            </main>
        </div>

        <!-- Mobile bottom navigation -->
        <nav class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white md:hidden" :aria-label="$t('My account')">
            <div v-if="moreOpen" id="more-menu" class="border-b border-line">
                <Link
                    v-for="item in secondary"
                    :key="item.label"
                    :href="href(item)"
                    class="block px-5 py-3 text-sm"
                    :class="isActive(item) ? 'font-semibold text-accent' : ''"
                >
                    {{ $t(item.label) }}
                </Link>
            </div>
            <ul class="grid grid-cols-5">
                <li v-for="item in primary" :key="item.label">
                    <Link
                        :href="href(item)"
                        class="flex flex-col items-center gap-1 py-2 text-[11px]"
                        :class="isActive(item) ? 'font-semibold text-accent' : 'text-muted'"
                        :aria-current="isActive(item) ? 'page' : undefined"
                    >
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
                        </svg>
                        {{ $t(item.label) }}
                    </Link>
                </li>
                <li>
                    <button
                        type="button"
                        class="flex w-full flex-col items-center gap-1 py-2 text-[11px]"
                        :class="moreActive || moreOpen ? 'font-semibold text-accent' : 'text-muted'"
                        :aria-expanded="moreOpen"
                        aria-controls="more-menu"
                        @click="moreOpen = !moreOpen"
                    >
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                            <path stroke-linecap="round" d="M5 12h.01M12 12h.01M19 12h.01" />
                        </svg>
                        {{ $t('More') }}
                    </button>
                </li>
            </ul>
        </nav>
    </div>
</template>
