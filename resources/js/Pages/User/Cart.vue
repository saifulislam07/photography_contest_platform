<script setup>
import { Link } from '@inertiajs/vue3';
import EntryCard from '@/Components/Entries/EntryCard.vue';
import UserLayout from '@/Layouts/UserLayout.vue';

defineProps({
    entries: { type: Array, required: true },
    summary: { type: Object, required: true },
    checkoutEnabled: { type: Boolean, default: false },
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
                <EntryCard v-for="entry in entries" :key="entry.id" :entry="entry" in-cart />
            </div>

            <aside class="h-fit border-t-2 border-ink bg-white p-5 lg:sticky lg:top-6">
                <h2 class="font-semibold">{{ $t('Summary') }}</h2>
                <dl class="mt-4 divide-y divide-line text-sm">
                    <div v-for="row in summary.categories" :key="row.categoryId" class="flex justify-between gap-4 py-2">
                        <dt>{{ row.category }}</dt>
                        <dd class="tabular-nums">{{ row.count === 1 ? $t('1 entry') : $t(':count entries', { count: row.count }) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 py-2 font-semibold">
                        <dt>{{ $t('Total') }}</dt>
                        <dd class="tabular-nums">{{ summary.totalEntries === 1 ? $t('1 entry') : $t(':count entries', { count: summary.totalEntries }) }}</dd>
                    </div>
                </dl>
                <!-- CHECKOUT SLOT: Phase 10 shows fees here; Phase 11 enables the button. -->
                <button type="button" class="btn mt-5 w-full bg-ink text-white disabled:cursor-not-allowed disabled:opacity-40" :disabled="!checkoutEnabled">
                    {{ $t('Checkout') }}
                </button>
                <p class="mt-3 text-center text-xs text-muted">{{ $t('Payment is coming next. Your entries are saved in the cart until then.') }}</p>
            </aside>
        </div>
    </UserLayout>
</template>
