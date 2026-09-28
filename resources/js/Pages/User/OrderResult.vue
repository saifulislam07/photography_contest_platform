<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted } from 'vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDateTime } from '@/utils/dates';

// Result page after the gateway: paid / pending (auto-refreshes) / failed with retry.
const props = defineProps({ order: { type: Object, required: true } });

const state = computed(() => {
    if (['refunded', 'partially_refunded'].includes(props.order.status)) return 'refunded';
    if (props.order.status === 'paid') return 'success';
    if (props.order.status === 'pending') return 'pending';
    return 'failed';
});

// While pending, look again every 5 seconds (the IPN may confirm it any moment).
let timer = null;
onMounted(() => {
    if (state.value === 'pending') {
        timer = setInterval(() => router.reload({ only: ['order'] }), 5000);
    }
});
onBeforeUnmount(() => clearInterval(timer));

const copy = {
    success: { title: 'Payment received', text: 'Thank you! Your entries are submitted and will go to the jury.', tone: 'border-green-700 bg-green-50 text-green-900' },
    pending: { title: 'Confirming your payment…', text: 'This usually takes a few seconds. You can leave this page; we will finish it in the background.', tone: 'border-blue-600 bg-blue-50 text-blue-900' },
    refunded: { title: 'Refunded', text: 'Money was returned for this order. The credit note is below.', tone: 'border-amber-600 bg-amber-50 text-amber-900' },
    failed: { title: 'Payment not completed', text: 'No money was taken for this attempt. Your entries are back in your cart, so you can try again.', tone: 'border-red-600 bg-red-50 text-red-900' },
};
</script>

<template>
    <UserLayout>
        <div class="max-w-3xl">
            <p class="text-sm text-muted">{{ $t('Order') }} <span class="font-mono">{{ order.number }}</span></p>

            <div class="mt-3 border-l-4 px-5 py-4" :class="copy[state].tone" role="status">
                <h1 class="font-serif text-3xl font-semibold">{{ $t(copy[state].title) }}</h1>
                <p class="mt-2">{{ $t(copy[state].text) }}</p>
            </div>

            <div class="mt-6 flex flex-wrap gap-3">
                <Link v-if="state === 'success'" :href="route('account.entries.index')" class="btn bg-ink text-white hover:bg-accent">{{ $t('See my entries') }}</Link>
                <Link v-if="state === 'failed'" :href="route('account.cart')" class="btn bg-ink text-white hover:bg-accent">{{ $t('Try again') }}</Link>
                <Link :href="route('account.payments')" class="btn border border-line bg-white hover:border-ink">{{ $t('All payments') }}</Link>
            </div>

            <section class="mt-8 bg-white p-5">
                <h2 class="font-semibold">{{ $t('Summary') }}</h2>
                <dl class="mt-3 divide-y divide-line text-sm">
                    <div v-for="entry in order.entries" :key="entry.code" class="flex justify-between gap-4 py-2">
                        <dt>
                            {{ entry.title || $t('Untitled') }}
                            <span class="block text-xs text-muted">{{ entry.category }} · <span class="font-mono">{{ entry.code }}</span></span>
                        </dt>
                        <dd class="shrink-0 tabular-nums">{{ entry.amount }}</dd>
                    </div>
                    <div v-for="discount in order.discounts" :key="discount.label" class="flex justify-between gap-4 py-2 text-green-800">
                        <dt>{{ discount.label }}</dt>
                        <dd class="tabular-nums">−{{ discount.amount.formatted }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 pt-3 text-base font-semibold">
                        <dt>{{ $t('Total') }}</dt>
                        <dd class="tabular-nums">{{ order.total }}</dd>
                    </div>
                </dl>
                <p v-if="order.refunded" class="mt-3 text-sm text-amber-900">{{ $t('Refunded: :amount', { amount: order.refunded }) }}</p>
                <ul v-if="order.invoices.length" class="mt-4 flex flex-wrap gap-4 text-sm">
                    <li v-for="invoice in order.invoices" :key="invoice.number">
                        <a v-if="invoice.ready" :href="invoice.url" class="font-medium underline underline-offset-4 hover:text-accent">{{ invoice.type }} {{ invoice.number }} (PDF)</a>
                        <span v-else class="text-muted">{{ invoice.type }} {{ invoice.number }} — {{ $t('being prepared…') }}</span>
                    </li>
                </ul>
                <p class="mt-4 text-xs text-muted">
                    {{ order.statusLabel }}
                    <template v-if="order.gateway"> · {{ order.gateway }}</template>
                    <template v-if="order.paidAt"> · {{ formatDateTime(order.paidAt) }}</template>
                </p>
            </section>
        </div>
    </UserLayout>
</template>
