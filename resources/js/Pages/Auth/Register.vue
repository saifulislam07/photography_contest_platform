<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AuthCard from '@/Components/AuthCard.vue';
import CountrySelect from '@/Components/CountrySelect.vue';
import Divider from '@/Components/Divider.vue';
import GoogleButton from '@/Components/GoogleButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import TurnstileWidget from '@/Components/TurnstileWidget.vue';

defineProps({
    countries: { type: Object, required: true },
});

const turnstile = ref(null);

const form = useForm({
    name: '',
    email: '',
    country: '',
    password: '',
    password_confirmation: '',
    terms: false,
    'cf-turnstile-response': '',
});

function submit() {
    form.post(route('register.store'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
            turnstile.value?.reset();
        },
    });
}
</script>

<template>
    <AuthCard title="Create your account" subtitle="Register to enter the contest.">
        <!-- A referral link or ambassador page sends people here with its invitation (Phase 24). -->
        <p v-if="$page.props.flash.status" class="mb-6 border-l-2 border-accent bg-accent/5 px-4 py-3 text-sm" role="status">{{ $page.props.flash.status }}</p>
        <GoogleButton label="Sign up with Google" />
        <Divider />

        <form class="space-y-4" novalidate @submit.prevent="submit">
            <div>
                <InputLabel for="name" :value="$t('Full name')" />
                <TextInput id="name" v-model="form.name" type="text" autocomplete="name" autofocus required />
                <InputError :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" :value="$t('Email')" />
                <TextInput id="email" v-model="form.email" type="email" autocomplete="email" required />
                <InputError :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="country" :value="$t('Country')" />
                <CountrySelect id="country" v-model="form.country" :countries="countries" />
                <InputError :message="form.errors.country" />
            </div>

            <div>
                <InputLabel for="password" :value="$t('Password')" />
                <TextInput id="password" v-model="form.password" type="password" autocomplete="new-password" required />
                <InputError :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" :value="$t('Confirm password')" />
                <TextInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.terms" type="checkbox" class="mt-0.5 rounded border-line text-accent" />
                    <span>
                        {{ $t('I accept the') }}
                        <a :href="route('legal.show', 'terms')" target="_blank" rel="noopener" class="underline">{{ $t('terms and conditions') }}</a>,
                        {{ $t('the') }}
                        <a :href="route('legal.show', 'rules')" target="_blank" rel="noopener" class="underline">{{ $t('contest rules') }}</a>
                        {{ $t('and the') }}
                        <a :href="route('legal.show', 'privacy')" target="_blank" rel="noopener" class="underline">{{ $t('privacy policy') }}</a>.
                    </span>
                </label>
                <InputError :message="form.errors.terms" />
            </div>

            <div>
                <TurnstileWidget ref="turnstile" v-model="form['cf-turnstile-response']" />
                <InputError :message="form.errors['cf-turnstile-response']" />
            </div>

            <PrimaryButton :disabled="form.processing">{{ $t('Create account') }}</PrimaryButton>
        </form>

        <p class="mt-6 text-center text-sm text-muted">
            {{ $t('Already registered?') }}
            <Link :href="route('login')" class="font-medium text-ink underline">{{ $t('Log in') }}</Link>
        </p>
    </AuthCard>
</template>
