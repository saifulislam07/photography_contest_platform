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
    <p v-if="done" role="status" class="rounded-md px-4 py-3 text-sm" :class="dark ? 'bg-white/10 text-white' : 'bg-green-50 text-green-800'">
        {{ $t('Almost done — check your inbox and click the link to confirm.') }}
    </p>
    <form v-else novalidate class="space-y-2" @submit.prevent="submit">
        <label :for="inputId" class="sr-only">{{ $t('Email address') }}</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input
                :id="inputId"
                v-model="form.email"
                type="email"
                required
                autocomplete="email"
                :placeholder="$t('Your email address')"
                class="min-w-0 flex-1 rounded-md border px-3 py-2.5 text-ink focus:ring-2 focus:ring-accent/40 focus:outline-none"
                :class="dark ? 'border-white/20 bg-white' : 'border-line bg-white'"
            />
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded-md bg-accent px-5 py-2.5 font-semibold text-white hover:bg-accent-dark disabled:opacity-60"
            >
                {{ $t(buttonLabel) }}
            </button>
        </div>
        <InputError :message="form.errors.email" />
        <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
        <InputError :message="form.errors['cf-turnstile-response']" />
        <p class="text-xs" :class="dark ? 'text-white/60' : 'text-muted'">{{ $t('We only email you about the contest. Unsubscribe any time.') }}</p>
    </form>
</template>
