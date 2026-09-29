<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/Components/InputError.vue';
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

// Appeal against a disqualification (once, within the appeal window).
const appealOpen = ref(false);
const appealForm = useForm({ reason: '' });
function submitAppeal() {
    appealForm.post(route('account.entries.appeal', props.entry.id), { preserveScroll: true, onSuccess: () => (appealOpen.value = false) });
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
            <p v-if="entry.moderationReason" class="mt-2 text-sm text-red-800">{{ entry.moderationReason }}</p>

            <!-- Shortlisted: proof requested -->
            <div v-if="entry.verification" class="mt-3 border-l-2 border-accent bg-accent/5 px-3 py-2 text-sm">
                <p class="font-medium">{{ $t('Your entry is shortlisted — we need to verify it.') }}</p>
                <Link :href="entry.verification.url" class="mt-1 inline-block font-medium underline underline-offset-4 hover:text-accent">
                    {{ entry.verification.status === 'submitted' ? $t('View what you sent') : $t('Send the files') }}
                </Link>
            </div>

            <!-- Appeal -->
            <p v-if="entry.appeal" class="mt-2 text-sm text-muted">{{ $t('Appeal') }}: {{ entry.appeal.statusLabel }}</p>
            <div v-else-if="entry.appealUntil" class="mt-3 text-sm">
                <button v-if="!appealOpen" type="button" class="font-medium underline underline-offset-4 hover:text-accent" @click="appealOpen = true">
                    {{ $t('Appeal this decision') }}
                </button>
                <form v-else class="space-y-2" novalidate @submit.prevent="submitAppeal">
                    <textarea v-model="appealForm.reason" rows="4" maxlength="3000" class="w-full border border-line p-2 text-sm"
                              :placeholder="$t('Explain why the decision is wrong. You can appeal only once.')"></textarea>
                    <InputError :message="appealForm.errors.reason" />
                    <div class="flex gap-3">
                        <button type="submit" class="btn bg-ink text-white hover:bg-accent" :disabled="appealForm.processing">{{ $t('Send appeal') }}</button>
                        <button type="button" class="text-muted" @click="appealOpen = false">{{ $t('Cancel') }}</button>
                    </div>
                </form>
            </div>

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
