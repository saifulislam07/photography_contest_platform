<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import EntryCard from '@/Components/Entries/EntryCard.vue';
import InputError from '@/Components/InputError.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDateTime } from '@/utils/dates';

const props = defineProps({
    entries: { type: Array, required: true },
    summary: { type: Object, required: true },
    price: { type: Object, default: null },
    currency: { type: Object, default: null },
    timezone: { type: String, default: null },
    gateways: { type: Array, default: () => [] },
    paymentsPaused: { type: Boolean, default: false },
    pendingOrder: { type: Object, default: null },
    checkoutEnabled: { type: Boolean, default: false },
    guardian: { type: Object, default: null }, // under 18: { required, consent }
    personalCoupons: { type: Array, default: () => [] }, // referral codes of this account (Phase 24)
});

const checkoutForm = useForm({ gateway: props.gateways[0]?.key ?? '' });
const isFree = computed(() => props.price?.total.amount === 0);

function checkout() {
    checkoutForm.post(route('account.checkout'), { preserveScroll: true });
}

function cancelPending() {
    router.post(route('account.orders.cancel', props.pendingOrder.number), {}, { preserveScroll: true });
}

// Entrants under 18: a parent or guardian confirms by email before checkout.
const guardianForm = useForm({
    guardian_name: props.guardian?.consent?.name ?? '',
    guardian_email: props.guardian?.consent?.email ?? '',
});
const guardianBlocks = computed(() => props.guardian?.required && !props.guardian?.consent?.confirmed);

function requestGuardianConsent() {
    guardianForm.post(route('account.guardian-consent'), { preserveScroll: true });
}

const couponForm = useForm({ code: '' });

function applyCoupon() {
    couponForm.post(route('account.cart.coupon'), { preserveScroll: true, onSuccess: () => couponForm.reset() });
}

function removeCoupon() {
    router.delete(route('account.cart.coupon.remove'), { preserveScroll: true });
}

function switchCurrency(value) {
    router.put(route('account.cart.currency'), { currency: value }, { preserveScroll: true });
}

// Whole days until the price change (at least 1 while it is still ahead).
const daysUntilRise = computed(() => {
    const at = props.price?.nextPriceChange?.at;
    if (!at) return null;
    return Math.max(1, Math.ceil((new Date(at) - new Date()) / 86400000));
});
</script>

<template>
    <UserLayout>
        <h1 class="mb-6 font-serif text-3xl font-semibold">{{ $t('Cart') }}</h1>

        <div v-if="!entries.length" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('Your cart is empty') }}</p>
            <p class="mx-auto mt-2 max-w-md text-muted">{{ $t('Finish an entry and choose “Add to cart”.') }}</p>
            <Link :href="route('account.entries.index')" class="btn mt-6 bg-ink text-white hover:bg-accent">{{ $t('Go to My Entries') }}</Link>
        </div>

        <div v-else class="grid gap-8 lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                <div v-if="price?.nextPriceChange" class="border-l-2 border-amber-600 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{
                        $t('Prices rise in :days days (:date). The same entries would then cost :amount.', {
                            days: daysUntilRise,
                            date: formatDateTime(price.nextPriceChange.at),
                            amount: price.nextPriceChange.subtotal.formatted,
                        })
                    }}
                </div>
                <EntryCard v-for="entry in entries" :key="entry.id" :entry="entry" in-cart />
            </div>

            <aside class="h-fit border-t-2 border-ink bg-white p-5 lg:sticky lg:top-6">
                <div class="flex items-baseline justify-between gap-3">
                    <h2 class="font-semibold">{{ $t('Summary') }}</h2>
                    <span v-if="price?.phaseLabel" class="text-xs text-muted">{{ $t(':phase prices', { phase: price.phaseLabel }) }}</span>
                </div>

                <!-- Currency -->
                <div v-if="currency?.canSwitch" class="mt-4 flex gap-1 text-xs" role="group" :aria-label="$t('Currency')">
                    <button
                        v-for="option in currency.options"
                        :key="option"
                        type="button"
                        class="flex-1 border px-2 py-1.5 font-semibold"
                        :class="option === currency.current ? 'border-ink bg-ink text-white' : 'border-line hover:border-ink'"
                        :aria-pressed="option === currency.current"
                        @click="switchCurrency(option)"
                    >
                        {{ option }}
                    </button>
                </div>

                <div v-if="price?.warnings.length" class="mt-4 border-l-2 border-red-600 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
                    <p v-for="warning in price.warnings" :key="warning">{{ warning }}</p>
                </div>

                <dl v-if="price" class="mt-4 divide-y divide-line text-sm">
                    <div v-for="line in price.lines" :key="line.categoryId" class="flex justify-between gap-4 py-2.5">
                        <dt>
                            {{ line.category }}
                            <span class="block text-xs text-muted">{{ line.description }}</span>
                        </dt>
                        <dd class="shrink-0 tabular-nums">{{ line.amount.formatted }}</dd>
                    </div>
                    <div v-if="price.discounts.length" class="flex justify-between gap-4 py-2.5">
                        <dt>{{ $t('Subtotal') }}</dt>
                        <dd class="tabular-nums">{{ price.subtotal.formatted }}</dd>
                    </div>
                    <div v-for="discount in price.discounts" :key="discount.label" class="flex justify-between gap-4 py-2.5 text-green-800">
                        <dt>
                            {{ discount.label }}
                            <button type="button" class="ml-1 text-xs text-muted underline hover:text-accent" @click="removeCoupon">{{ $t('remove') }}</button>
                        </dt>
                        <dd class="shrink-0 tabular-nums">−{{ discount.amount.formatted }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 pt-3 text-base font-semibold">
                        <dt>{{ $t('Total') }}</dt>
                        <dd class="tabular-nums">{{ price.total.formatted }}</dd>
                    </div>
                </dl>

                <!-- A saved coupon that stopped being valid (e.g. used up meanwhile). -->
                <p v-if="price?.couponRejection" class="mt-3 text-sm text-accent">
                    {{ price.couponRejection.code }}: {{ price.couponRejection.message }}
                    <button type="button" class="ml-1 underline" @click="removeCoupon">{{ $t('remove') }}</button>
                </p>

                <form v-if="price && !price.coupon" class="mt-5" novalidate @submit.prevent="applyCoupon">
                    <label for="coupon" class="mb-1.5 block text-xs font-medium">{{ $t('Coupon code') }}</label>
                    <div class="flex">
                        <input
                            id="coupon"
                            v-model="couponForm.code"
                            type="text"
                            maxlength="40"
                            autocomplete="off"
                            class="min-w-0 flex-1 border border-r-0 border-line px-3 py-2 text-sm uppercase focus:border-ink focus:outline-none"
                        />
                        <button type="submit" class="btn border border-ink px-4 py-2 hover:bg-ink hover:text-white" :disabled="couponForm.processing || !couponForm.code">
                            {{ $t('Apply') }}
                        </button>
                    </div>
                    <InputError :message="couponForm.errors.code" />
                    <p v-for="personal in personalCoupons" :key="personal.code" class="mt-2 text-sm">
                        {{ $t('Your code :code gives :percent% off.', { code: personal.code, percent: personal.percent }) }}
                        <button type="button" class="underline underline-offset-4 hover:text-accent" @click="couponForm.code = personal.code; applyCoupon()">{{ $t('Use it') }}</button>
                    </p>
                </form>

                <!-- An unfinished payment holds these entries. -->
                <div v-if="pendingOrder" class="mt-5 border-l-2 border-blue-600 bg-blue-50 px-3 py-3 text-sm text-blue-900">
                    <p class="font-semibold">{{ $t('Payment in progress') }} · {{ pendingOrder.number }}</p>
                    <p class="mt-1">{{ $t('If you already paid, it will be confirmed shortly. Otherwise pay again or cancel.') }}</p>
                    <div class="mt-2 flex gap-4">
                        <Link :href="route('account.orders.show', pendingOrder.number)" class="font-medium underline">{{ $t('View order') }}</Link>
                        <button type="button" class="underline" @click="cancelPending">{{ $t('Cancel payment') }}</button>
                    </div>
                </div>

                <!-- Under 18: guardian consent before checkout. -->
                <section v-if="guardian?.required" class="mt-5 border-l-2 px-3 py-3 text-sm" :class="guardianBlocks ? 'border-amber-500 bg-amber-50 text-amber-950' : 'border-emerald-600 bg-emerald-50 text-emerald-900'">
                    <template v-if="guardian.consent?.confirmed">
                        <p class="font-semibold">{{ $t('Parental consent confirmed') }}</p>
                        <p class="mt-1">{{ $t(':name agreed to your entry.', { name: guardian.consent.name }) }}</p>
                    </template>
                    <template v-else>
                        <p class="font-semibold">{{ $t('A parent or guardian must agree') }}</p>
                        <p class="mt-1">{{ $t('Because you are under 18, we email a parent or guardian a link to confirm your entry. You can pay once they have confirmed.') }}</p>
                        <p v-if="guardian.consent" class="mt-2">{{ $t('Waiting for :email to confirm.', { email: guardian.consent.email }) }}</p>
                        <form class="mt-3 space-y-2" novalidate @submit.prevent="requestGuardianConsent">
                            <label class="block">
                                <span class="mb-1 block text-xs font-medium">{{ $t("Parent's or guardian's name") }}</span>
                                <input v-model="guardianForm.guardian_name" type="text" required maxlength="150" autocomplete="off" class="w-full border border-line bg-white px-3 py-2 text-sm text-ink" />
                                <InputError :message="guardianForm.errors.guardian_name" />
                            </label>
                            <label class="block">
                                <span class="mb-1 block text-xs font-medium">{{ $t('Their email address') }}</span>
                                <input v-model="guardianForm.guardian_email" type="email" required maxlength="255" autocomplete="off" class="w-full border border-line bg-white px-3 py-2 text-sm text-ink" />
                                <InputError :message="guardianForm.errors.guardian_email" />
                            </label>
                            <button type="submit" class="btn w-full border border-ink bg-white text-ink hover:bg-ink hover:text-white" :disabled="guardianForm.processing">
                                {{ guardian.consent ? $t('Send the email again') : $t('Ask for consent') }}
                            </button>
                        </form>
                    </template>
                </section>

                <form v-if="price && !pendingOrder" class="mt-5 space-y-3" novalidate @submit.prevent="checkout">
                    <fieldset v-if="!isFree && gateways.length" class="space-y-2">
                        <legend class="mb-1.5 text-xs font-medium">{{ $t('Payment method') }}</legend>
                        <label v-for="gateway in gateways" :key="gateway.key" class="flex cursor-pointer items-center gap-3 border px-3 py-2.5 text-sm" :class="checkoutForm.gateway === gateway.key ? 'border-ink' : 'border-line'">
                            <input v-model="checkoutForm.gateway" type="radio" name="gateway" :value="gateway.key" class="accent-[var(--color-ink)]" />
                            {{ gateway.label }}
                        </label>
                    </fieldset>
                    <p v-else-if="!isFree && paymentsPaused" class="text-sm text-accent">{{ $t('Online payment is paused for a short while. Your cart is saved — please try again soon.') }}</p>
                    <p v-else-if="!isFree" class="text-sm text-accent">{{ $t('Online payment in :currency is not available yet. Please check back soon.', { currency: price.currency }) }}</p>

                    <InputError :message="checkoutForm.errors.gateway || checkoutForm.errors.cart || checkoutForm.errors.code || checkoutForm.errors.guardian" />

                    <button
                        type="submit"
                        class="btn w-full bg-ink text-white hover:bg-accent disabled:cursor-not-allowed disabled:opacity-40"
                        :disabled="checkoutForm.processing || !checkoutEnabled || !price.payable || guardianBlocks || (!isFree && !checkoutForm.gateway)"
                    >
                        {{ isFree ? $t('Submit entries (no payment needed)') : $t('Pay :amount', { amount: price.total.formatted }) }}
                    </button>
                    <p class="text-center text-xs text-muted">{{ $t('Your entries are submitted as soon as the payment is confirmed.') }}</p>
                </form>
            </aside>
        </div>
    </UserLayout>
</template>
