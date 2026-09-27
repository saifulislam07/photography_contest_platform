<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import StatusMessage from '@/Components/StatusMessage.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';
import PageHeader from '@/Components/Site/PageHeader.vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    intro: { type: String, default: null },
    supportEmail: { type: String, required: true },
});

const user = usePage().props.auth.user;
const turnstile = ref(null);
const form = useForm({
    name: user?.name ?? '',
    email: user?.email ?? '',
    subject: '',
    message: '',
    'cf-turnstile-response': '',
});

function submit() {
    form.post(route('contact.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('subject', 'message'),
        onFinish: () => turnstile.value?.reset(),
    });
}
</script>

<template>
    <PublicLayout>
        <PageHeader :title="$t('Contact')" :lead="$t('Questions about entering, payments or results? We are happy to help.')" />

        <div class="mx-auto grid max-w-5xl gap-12 px-4 py-12 md:px-8 lg:grid-cols-5">
            <div class="space-y-4 lg:col-span-2">
                <div v-if="intro" class="prose-content" v-html="intro" />
                <p class="text-sm text-muted">
                    {{ $t('You can also email us at') }}
                    <a :href="`mailto:${supportEmail}`" class="text-accent underline">{{ supportEmail }}</a>.
                </p>
                <p class="text-sm text-muted">
                    {{ $t('Many answers are in the') }}
                    <a :href="route('faq')" class="text-accent underline">{{ $t('FAQ') }}</a>.
                </p>
            </div>

            <form class="space-y-4 rounded-xl border border-line bg-white p-6 lg:col-span-3" novalidate @submit.prevent="submit">
                <StatusMessage :message="$page.props.flash.status" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="name" :value="$t('Name')" />
                        <TextInput id="name" v-model="form.name" autocomplete="name" required />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div>
                        <InputLabel for="email" :value="$t('Email')" />
                        <TextInput id="email" v-model="form.email" type="email" autocomplete="email" required />
                        <InputError :message="form.errors.email" />
                    </div>
                </div>
                <div>
                    <InputLabel for="subject" :value="$t('Subject')" />
                    <TextInput id="subject" v-model="form.subject" required maxlength="200" />
                    <InputError :message="form.errors.subject" />
                </div>
                <div>
                    <InputLabel for="message" :value="$t('Message')" />
                    <textarea
                        id="message"
                        v-model="form.message"
                        rows="6"
                        required
                        maxlength="5000"
                        class="block w-full rounded-md border border-line bg-white px-3 py-2 text-ink shadow-sm focus:border-accent focus:ring-2 focus:ring-accent/30 focus:outline-none"
                    />
                    <InputError :message="form.errors.message" />
                </div>

                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                <InputError :message="form.errors['cf-turnstile-response']" />

                <PrimaryButton :disabled="form.processing">{{ $t('Send message') }}</PrimaryButton>
            </form>
        </div>
    </PublicLayout>
</template>
