<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    email: { type: String, required: true },
    unsubscribed: { type: Boolean, default: false },
    action: { type: String, required: true }, // signed URL
    question: { type: String, default: null }, // per-category unsubscribe (email links)
});

const form = useForm({});

function submit() {
    form.post(props.action);
}
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-2xl px-5 py-24 text-center md:py-36">
            <h1 class="font-serif text-5xl font-medium tracking-tight">{{ $t('Unsubscribe') }}</h1>
            <p v-if="unsubscribed" class="mt-4 text-lg text-muted">{{ $t(':email is already unsubscribed.', { email }) }}</p>
            <template v-else>
                <p class="mt-4 text-lg text-muted">{{ question ?? $t('Stop sending the newsletter to :email?', { email }) }}</p>
                <form class="mt-8" @submit.prevent="submit">
                    <button type="submit" :disabled="form.processing" class="btn bg-ink text-white hover:bg-accent">
                        {{ $t('Unsubscribe') }}
                    </button>
                </form>
            </template>
        </section>
    </PublicLayout>
</template>
