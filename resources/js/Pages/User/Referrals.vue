<script setup>
import { ref } from 'vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDate } from '@/utils/dates';

// Invite friends (Phase 24): the personal referral link, what it gives, and the rewards earned.
const props = defineProps({
    enabled: { type: Boolean, default: true },
    link: { type: String, required: true },
    code: { type: String, required: true },
    discount: { type: Number, required: true },
    reward: { type: Number, required: true },
    stats: { type: Object, required: true },
    referrals: { type: Array, default: () => [] },
    coupons: { type: Array, default: () => [] },
});

const copied = ref(false);
async function copy() {
    try {
        await navigator.clipboard.writeText(props.link);
        copied.value = true;
        setTimeout(() => (copied.value = false), 2500);
    } catch {
        copied.value = false;
    }
}
const shareText = encodeURIComponent('Enter the photography awards with my link and get a discount:');
const share = [
    { label: 'WhatsApp', href: `https://wa.me/?text=${shareText}%20${encodeURIComponent(props.link)}` },
    { label: 'Facebook', href: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(props.link)}` },
    { label: 'X', href: `https://twitter.com/intent/tweet?url=${encodeURIComponent(props.link)}&text=${shareText}` },
    { label: 'Email', href: `mailto:?subject=${encodeURIComponent('Join me in the photography awards')}&body=${shareText}%20${encodeURIComponent(props.link)}` },
];
</script>

<template>
    <UserLayout :title="$t('Invite friends')">
        <div v-if="!enabled" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('Invitations are paused') }}</p>
            <p class="mt-2 text-muted">{{ $t('The referral programme is not running at the moment.') }}</p>
        </div>

        <template v-else>
            <section class="bg-ink p-6 text-white md:p-8">
                <p class="eyebrow text-white/70">{{ $t('Your invitation link') }}</p>
                <p class="mt-3 max-w-2xl font-serif text-2xl leading-snug md:text-3xl">
                    {{ $t('Friends get :discount% off their first entries. When they pay, you get :reward% off your next ones.', { discount, reward }) }}
                </p>
                <div class="mt-6 flex flex-col gap-2 sm:flex-row">
                    <input :value="link" readonly class="min-w-0 flex-1 border border-white/30 bg-white/10 px-4 py-3 font-mono text-sm text-white" :aria-label="$t('Your invitation link')" @focus="$event.target.select()" />
                    <button type="button" class="btn bg-white text-ink hover:bg-accent hover:text-white" @click="copy">{{ copied ? $t('Copied') : $t('Copy link') }}</button>
                </div>
                <ul class="mt-4 flex flex-wrap gap-4 text-sm">
                    <li v-for="item in share" :key="item.label">
                        <a :href="item.href" target="_blank" rel="noopener noreferrer" class="border-b border-white/60 pb-0.5 hover:border-white">{{ item.label }}</a>
                    </li>
                </ul>
            </section>

            <dl class="mt-6 grid grid-cols-2 gap-4">
                <div class="bg-white p-5"><dt class="eyebrow text-muted">{{ $t('Signed up') }}</dt><dd class="mt-1 font-serif text-4xl tabular-nums">{{ stats.signedUp }}</dd></div>
                <div class="bg-white p-5"><dt class="eyebrow text-muted">{{ $t('Paid — rewards earned') }}</dt><dd class="mt-1 font-serif text-4xl tabular-nums">{{ stats.paid }}</dd></div>
            </dl>

            <section v-if="coupons.length" class="mt-8">
                <h2 class="font-serif text-2xl">{{ $t('Your discount codes') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ $t('Personal codes: only your account can use them. Enter one in your cart.') }}</p>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    <li v-for="coupon in coupons" :key="coupon.code" class="flex items-center justify-between gap-4 bg-white p-4" :class="coupon.used || coupon.expired ? 'opacity-60' : ''">
                        <span>
                            <span class="block font-mono text-lg">{{ coupon.code }}</span>
                            <span class="text-sm text-muted">{{ coupon.percent }}% · {{ coupon.description }}</span>
                        </span>
                        <span class="text-right text-xs text-muted">
                            <template v-if="coupon.used">{{ $t('Used') }}</template>
                            <template v-else-if="coupon.expired">{{ $t('Expired') }}</template>
                            <template v-else-if="coupon.until">{{ $t('Until :date', { date: formatDate(coupon.until) }) }}</template>
                        </span>
                    </li>
                </ul>
            </section>

            <section class="mt-8">
                <h2 class="font-serif text-2xl">{{ $t('Friends who joined') }}</h2>
                <p v-if="!referrals.length" class="mt-2 text-muted">{{ $t('Nobody yet — share your link to get started.') }}</p>
                <ul v-else class="mt-4 divide-y divide-line border-y border-line bg-white">
                    <li v-for="(referral, i) in referrals" :key="i" class="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                        <span>{{ referral.name }} <span class="text-muted">· {{ formatDate(referral.date) }}</span></span>
                        <span :class="referral.status === 'rewarded' ? 'text-green-800' : 'text-muted'">{{ referral.statusLabel }}</span>
                    </li>
                </ul>
                <p class="mt-3 text-xs text-muted">{{ $t('Rewards are given when a friend pays for their first entries. Accounts that look like your own (same connection, same company email domain or payment) do not count.') }}</p>
            </section>
        </template>
    </UserLayout>
</template>
