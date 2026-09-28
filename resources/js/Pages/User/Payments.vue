<script setup>
import { Link } from '@inertiajs/vue3';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDateTime } from '@/utils/dates';

defineProps({ orders: { type: Array, required: true } });

const tone = {
    paid: 'bg-green-100 text-green-900',
    pending: 'bg-blue-100 text-blue-900',
    failed: 'bg-red-100 text-red-900',
    cancelled: 'bg-stone text-muted',
    expired: 'bg-stone text-muted',
    refunded: 'bg-amber-100 text-amber-900',
    partially_refunded: 'bg-amber-100 text-amber-900',
};
</script>

<template>
    <UserLayout>
        <h1 class="mb-6 font-serif text-3xl font-semibold">{{ $t('Payments') }}</h1>

        <div v-if="!orders.length" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('No payments yet') }}</p>
            <p class="mt-2 text-muted">{{ $t('Your orders and receipts will appear here after checkout.') }}</p>
        </div>

        <div v-else class="overflow-x-auto bg-white">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line text-xs tracking-wide text-muted uppercase">
                    <tr>
                        <th class="px-4 py-3">{{ $t('Order') }}</th>
                        <th class="px-4 py-3">{{ $t('Date') }}</th>
                        <th class="px-4 py-3">{{ $t('Entries') }}</th>
                        <th class="px-4 py-3">{{ $t('Status') }}</th>
                        <th class="px-4 py-3">{{ $t('Invoice') }}</th>
                        <th class="px-4 py-3 text-right">{{ $t('Total') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="order in orders" :key="order.number" class="hover:bg-paper">
                        <td class="px-4 py-3"><Link :href="route('account.orders.show', order.number)" class="font-mono font-medium underline-offset-4 hover:underline">{{ order.number }}</Link></td>
                        <td class="px-4 py-3 whitespace-nowrap text-muted">{{ formatDateTime(order.paidAt ?? order.createdAt) }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ order.entries }}</td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 text-xs font-medium" :class="tone[order.status]">{{ order.statusLabel }}</span></td>
                        <td class="px-4 py-3">
                            <template v-for="invoice in order.invoices" :key="invoice.number">
                                <a v-if="invoice.ready" :href="invoice.url" class="mr-3 underline underline-offset-4 hover:text-accent">{{ invoice.number }}</a>
                            </template>
                        </td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ order.total }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </UserLayout>
</template>
