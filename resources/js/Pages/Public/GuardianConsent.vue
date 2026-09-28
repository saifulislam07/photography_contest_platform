<script setup>
import { useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

// Opened by a parent or guardian from the consent email (no account needed).
const props = defineProps({
    guardianName: { type: String, required: true },
    entrantName: { type: String, required: true },
    editionName: { type: String, required: true },
    confirmed: { type: Boolean, default: false },
    action: { type: String, required: true },
    rulesUrl: { type: String, required: true },
    privacyUrl: { type: String, required: true },
});

const form = useForm({ agree: false });

function confirm() {
    form.post(props.action, { preserveScroll: true });
}
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-2xl px-5 py-20 md:py-28">
            <p class="eyebrow text-muted">{{ editionName }}</p>
            <h1 class="mt-3 font-serif text-4xl font-medium tracking-tight md:text-5xl">{{ $t('Parental consent') }}</h1>

            <div v-if="confirmed" class="mt-8 border-l-2 border-emerald-600 bg-emerald-50 px-5 py-4 text-emerald-900">
                <p class="font-semibold">{{ $t('Thank you — consent confirmed.') }}</p>
                <p class="mt-1">{{ $t(':name can now complete their entry.', { name: entrantName }) }}</p>
            </div>

            <template v-else>
                <p class="mt-6 text-lg leading-relaxed text-muted">
                    {{ $t('Hello :guardian. :entrant, who is under 18, would like to enter :edition and named you as their parent or guardian.', { guardian: guardianName, entrant: entrantName, edition: editionName }) }}
                </p>
                <p class="mt-4 leading-relaxed text-muted">
                    {{ $t('By agreeing you confirm that you are their parent or legal guardian, that they may enter the contest under its rules, and that their photographs and name may be shown if they are selected.') }}
                </p>
                <p class="mt-4 text-sm">
                    <a :href="rulesUrl" target="_blank" class="underline underline-offset-4 hover:text-accent">{{ $t('Contest rules') }}</a>
                    <span class="mx-2 text-muted">·</span>
                    <a :href="privacyUrl" target="_blank" class="underline underline-offset-4 hover:text-accent">{{ $t('Privacy policy') }}</a>
                </p>

                <form class="mt-8 space-y-5" novalidate @submit.prevent="confirm">
                    <label class="flex items-start gap-3">
                        <input v-model="form.agree" type="checkbox" class="mt-1 accent-ink" />
                        <span>{{ $t('I am the parent or legal guardian of :name and I agree to their entry.', { name: entrantName }) }}</span>
                    </label>
                    <InputError :message="form.errors.agree" />
                    <button type="submit" class="btn bg-ink text-white hover:bg-accent" :disabled="form.processing || !form.agree">
                        {{ $t('Give consent') }}
                    </button>
                    <p class="text-xs text-muted">{{ $t('We record the date, time and IP address of your consent. If you do not agree, simply ignore this page.') }}</p>
                </form>
            </template>
        </section>
    </PublicLayout>
</template>
