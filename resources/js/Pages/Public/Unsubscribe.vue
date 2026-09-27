<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
    email: { type: String, required: true },
    unsubscribed: { type: Boolean, default: false },
    action: { type: String, required: true }, // signed URL
});

const form = useForm({});

function submit() {
    form.post(props.action);
}
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-xl px-4 py-24 text-center">
            <h1 class="font-serif text-4xl font-bold">{{ $t('Unsubscribe') }}</h1>
            <p v-if="unsubscribed" class="mt-4 text-lg text-muted">{{ $t(':email is already unsubscribed.', { email }) }}</p>
            <template v-else>
                <p class="mt-4 text-lg text-muted">{{ $t('Stop sending the newsletter to :email?', { email }) }}</p>
                <form class="mt-8" @submit.prevent="submit">
                    <button type="submit" :disabled="form.processing" class="rounded-md bg-accent px-6 py-3 font-semibold text-white hover:bg-accent-dark">
                        {{ $t('Unsubscribe') }}
                    </button>
                </form>
            </template>
        </section>
    </PublicLayout>
</template>
