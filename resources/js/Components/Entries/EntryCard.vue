<script setup>
import { Link, router } from '@inertiajs/vue3';
import { trans } from '@/i18n';

// One entry row in My Entries / the cart.
const props = defineProps({
    entry: { type: Object, required: true },
    inCart: { type: Boolean, default: false },
});

const badge = {
    draft: 'bg-stone text-ink',
    in_cart: 'bg-amber-100 text-amber-900',
    pending_payment: 'bg-blue-100 text-blue-900',
    submitted: 'bg-green-100 text-green-900',
    withdrawn: 'bg-stone text-muted',
    rejected: 'bg-red-100 text-red-900',
    disqualified: 'bg-red-100 text-red-900',
};

const options = { preserveScroll: true };

function addToCart() {
    router.post(route('account.cart.add', props.entry.id), {}, options);
}

function removeFromCart() {
    router.delete(route('account.cart.remove', props.entry.id), options);
}

function destroy() {
    if (window.confirm(trans('Delete this draft? Its images stay in your uploads.'))) {
        router.delete(route('account.entries.destroy', props.entry.id), options);
    }
}
</script>

<template>
    <article class="flex gap-4 bg-white p-4">
        <div class="relative size-24 shrink-0 bg-stone sm:size-28">
            <img v-if="entry.thumbUrl" :src="entry.thumbUrl" :alt="entry.title ?? ''" class="size-full object-cover" loading="lazy" />
            <span v-if="entry.images.length > 1" class="absolute right-1 bottom-1 bg-white/90 px-1.5 text-[11px] tabular-nums">{{ entry.images.length }}</span>
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="px-2 py-0.5 font-medium" :class="badge[entry.status]">{{ entry.statusLabel }}</span>
                <span class="font-mono text-muted">{{ entry.code }}</span>
            </div>
            <h3 class="mt-1.5 truncate font-serif text-lg">{{ entry.title || $t('Untitled') }}</h3>
            <p class="text-sm text-muted">
                {{ entry.category.name }} · {{ entry.type === 'series' ? $t(':count images', { count: entry.images.length }) : $t('Single image') }}
            </p>
            <p v-if="entry.duplicateOfOwn" class="mt-2 text-xs text-amber-800">
                {{ $t('One of these images looks very similar to another image you uploaded. Our team will check it.') }}
            </p>

            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm">
                <Link v-if="entry.canEdit" :href="route('account.entries.edit', entry.id)" class="font-medium underline underline-offset-4 hover:text-accent">{{ $t('Edit') }}</Link>
                <button v-if="entry.status === 'draft'" type="button" class="font-medium underline underline-offset-4 hover:text-accent" @click="addToCart">{{ $t('Add to cart') }}</button>
                <button v-if="entry.status === 'in_cart'" type="button" class="font-medium underline underline-offset-4 hover:text-accent" @click="removeFromCart">
                    {{ inCart ? $t('Remove') : $t('Remove from cart') }}
                </button>
                <button v-if="entry.canDelete" type="button" class="text-muted underline underline-offset-4 hover:text-accent" @click="destroy">{{ $t('Delete') }}</button>
            </div>
        </div>
    </article>
</template>
