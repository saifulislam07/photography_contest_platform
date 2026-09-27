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
        <PageHeader :eyebrow="$t('Get in touch')" :title="$t('Contact')" :lead="$t('Questions about entering, payments or results? We are happy to help.')" />

        <div class="container-page grid gap-14 py-14 md:py-20 lg:grid-cols-12">
            <div class="space-y-8 lg:col-span-4">
                <div v-if="intro" class="prose-content text-ink/80" v-html="intro" />
                <div class="border-t border-ink pt-5">
                    <p class="eyebrow text-muted">{{ $t('Email') }}</p>
                    <a :href="`mailto:${supportEmail}`" class="mt-2 block font-serif text-2xl break-all hover:text-accent">{{ supportEmail }}</a>
                </div>
                <div class="border-t border-line pt-5">
                    <p class="eyebrow text-muted">{{ $t('Quick answers') }}</p>
                    <p class="mt-2 text-sm text-muted">
                        {{ $t('Many answers are in the') }}
                        <a :href="route('faq')" class="text-ink underline underline-offset-4 hover:text-accent">{{ $t('FAQ') }}</a>.
                    </p>
                </div>
            </div>

            <form class="space-y-5 border-t-2 border-ink bg-white p-6 md:p-10 lg:col-span-7 lg:col-start-6" novalidate @submit.prevent="submit">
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
                        class="block w-full border border-line bg-white px-3.5 py-2.5 text-ink focus:border-ink focus:ring-0 focus:outline-none"
                    />
                    <InputError :message="form.errors.message" />
                </div>

                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                <InputError :message="form.errors['cf-turnstile-response']" />

                <PrimaryButton class="sm:w-auto" :disabled="form.processing">{{ $t('Send message') }}</PrimaryButton>
            </form>
        </div>
    </PublicLayout>
</template>
