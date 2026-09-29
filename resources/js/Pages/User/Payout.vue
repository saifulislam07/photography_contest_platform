<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/Components/InputError.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDateTime } from '@/utils/dates';

// A winner tells us how to pay their prize (Phase 18). Saved details only come back masked.
const props = defineProps({
    payout: { type: Object, required: true },
    methods: { type: Array, required: true },
});

const form = useForm({ method: props.payout.method ?? '', details: {} });
const method = computed(() => props.methods.find((m) => m.value === form.method));

function submit() {
    form.put(route('account.payouts.update', props.payout.id), {
        preserveScroll: true,
        onSuccess: () => form.reset('details'),
    });
}
</script>

<template>
    <UserLayout :title="$t('Prize payment')">
        <div class="max-w-2xl space-y-6">
            <Link :href="route('account.results')" class="text-sm text-muted hover:text-ink">&larr; {{ $t('Results') }}</Link>

            <section class="border-t-4 border-accent bg-white p-5">
                <p class="eyebrow text-accent">{{ payout.edition }}</p>
                <h1 class="mt-2 font-serif text-3xl">{{ payout.prize }}</h1>
                <p class="mt-1 text-muted">“{{ payout.entryTitle || $t('Untitled') }}”</p>
                <p class="mt-4 text-2xl font-semibold tabular-nums">{{ payout.amount }}</p>
                <p class="mt-1 text-sm">
                    {{ $t('Status') }}: <strong>{{ payout.statusLabel }}</strong>
                    <template v-if="payout.paidAt"> · {{ formatDateTime(payout.paidAt) }}</template>
                    <template v-if="payout.reference"> · {{ $t('Reference') }} <span class="font-mono">{{ payout.reference }}</span></template>
                </p>
            </section>

            <section v-if="payout.method" class="bg-white p-5">
                <h2 class="font-semibold">{{ $t('Saved details') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ methods.find((m) => m.value === payout.method)?.label }} · {{ $t('sent :date', { date: formatDateTime(payout.submittedAt) }) }}</p>
                <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                    <div v-for="(value, key) in payout.saved" :key="key">
                        <dt class="text-muted">{{ methods.find((m) => m.value === payout.method)?.fields.find((f) => f.key === key)?.label ?? key }}</dt>
                        <dd class="font-mono">{{ value }}</dd>
                    </div>
                </dl>
            </section>

            <form v-if="payout.acceptsDetails" class="space-y-4 bg-white p-5" novalidate @submit.prevent="submit">
                <h2 class="font-semibold">{{ payout.method ? $t('Change payment details') : $t('How should we pay you?') }}</h2>
                <p class="text-sm text-muted">{{ $t('Your details are stored encrypted and seen only by our finance team.') }}</p>

                <fieldset class="flex flex-wrap gap-2">
                    <legend class="sr-only">{{ $t('Payment method') }}</legend>
                    <label v-for="option in methods" :key="option.value"
                           class="cursor-pointer border px-4 py-2 text-sm"
                           :class="form.method === option.value ? 'border-ink bg-ink text-white' : 'border-line hover:border-ink'">
                        <input v-model="form.method" type="radio" name="method" :value="option.value" class="sr-only" />
                        {{ option.label }}
                    </label>
                </fieldset>
                <InputError :message="form.errors.method" />

                <template v-if="method">
                    <label v-for="field in method.fields" :key="field.key" class="block">
                        <span class="mb-1 block text-sm font-medium">{{ field.label }}<span v-if="!field.required" class="font-normal text-muted"> ({{ $t('optional') }})</span></span>
                        <textarea v-if="field.multiline" v-model="form.details[field.key]" rows="3" class="w-full border border-line p-2 text-sm"></textarea>
                        <input v-else v-model="form.details[field.key]" type="text" autocomplete="off" class="w-full border border-line p-2 text-sm" />
                        <InputError :message="form.errors[`details.${field.key}`]" />
                    </label>

                    <button type="submit" class="btn bg-ink text-white hover:bg-accent" :disabled="form.processing">{{ $t('Save payment details') }}</button>
                </template>
            </form>

            <p v-else class="bg-white p-5 text-sm text-muted">{{ $t('The payment is under way. Contact us if something needs to change.') }}</p>
        </div>
    </UserLayout>
</template>
