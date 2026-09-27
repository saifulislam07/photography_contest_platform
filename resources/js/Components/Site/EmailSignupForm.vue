<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/Components/InputError.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';

// Email-only sign-up for the notify-me list or the newsletter (both double opt-in).
const props = defineProps({
    list: { type: String, default: 'notify' }, // notify | newsletter
    source: { type: String, default: 'home' },
    buttonLabel: { type: String, default: 'Notify me' },
    dark: { type: Boolean, default: false },
});

const done = ref(false);
const turnstile = ref(null);
const inputId = `signup-${props.list}-${props.source}`;
const form = useForm({ email: '', source: props.source, 'cf-turnstile-response': '' });

function submit() {
    form.post(route(props.list === 'notify' ? 'notify.store' : 'newsletter.store'), {
        preserveScroll: true,
        onSuccess: () => {
            done.value = true;
            form.reset('email');
        },
        onFinish: () => turnstile.value?.reset(),
    });
}
</script>

<template>
    <p v-if="done" role="status" class="border-l-2 px-4 py-3 text-sm" :class="dark ? 'border-white bg-white/10 text-white' : 'border-green-700 bg-green-50 text-green-900'">
        {{ $t('Almost done — check your inbox and click the link to confirm.') }}
    </p>
    <form v-else novalidate class="space-y-3" @submit.prevent="submit">
        <label :for="inputId" class="sr-only">{{ $t('Email address') }}</label>
        <div class="flex flex-col gap-2 sm:flex-row sm:gap-0">
            <input
                :id="inputId"
                v-model="form.email"
                type="email"
                required
                autocomplete="email"
                :placeholder="$t('Your email address')"
                class="min-w-0 flex-1 border px-4 py-3 text-ink placeholder:text-muted focus:border-ink focus:outline-none"
                :class="dark ? 'border-white bg-white' : 'border-line bg-white sm:border-r-0'"
            />
            <button
                type="submit"
                :disabled="form.processing"
                class="btn disabled:opacity-60"
                :class="dark ? 'bg-white text-ink hover:bg-ink hover:text-white' : 'bg-ink text-white hover:bg-accent'"
            >
                {{ $t(buttonLabel) }}
            </button>
        </div>
        <InputError :message="form.errors.email" />
        <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
        <InputError :message="form.errors['cf-turnstile-response']" />
        <p class="text-xs" :class="dark ? 'text-white/70' : 'text-muted'">{{ $t('We only email you about the contest. Unsubscribe any time.') }}</p>
    </form>
</template>
