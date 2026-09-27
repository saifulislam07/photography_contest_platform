<script setup>
import { useForm } from '@inertiajs/vue3';
import AuthCard from '@/Components/AuthCard.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';

defineProps({
    required: { type: Boolean, default: false },
    enabled: { type: Boolean, default: false },
    confirmed: { type: Boolean, default: false },
    qrCodeSvg: { type: String, default: null },
    setupKey: { type: String, default: null },
    recoveryCodes: { type: Array, default: null },
    continueUrl: { type: String, required: true },
});

const enableForm = useForm({});
const confirmForm = useForm({ code: '' });

function enable() {
    enableForm.post(route('two-factor.enable'), { preserveScroll: true });
}

function confirm() {
    confirmForm.post(route('two-factor.confirm'), {
        errorBag: 'confirmTwoFactorAuthentication',
        preserveScroll: true,
        onFinish: () => confirmForm.reset(),
    });
}
</script>

<template>
    <AuthCard
        title="Two-factor authentication"
        :subtitle="
            required
                ? 'Your role requires two-factor authentication. Set it up to continue.'
                : 'Add an extra layer of security to your account.'
        "
    >
        <!-- Step 1: start -->
        <div v-if="!enabled">
            <p class="mb-4 text-sm text-muted">
                {{ $t("You'll need an authenticator app such as Google Authenticator, 1Password, Authy or Microsoft Authenticator.") }}
            </p>
            <form @submit.prevent="enable">
                <PrimaryButton :disabled="enableForm.processing">{{ $t('Enable two-factor authentication') }}</PrimaryButton>
            </form>
        </div>

        <!-- Step 2: scan and confirm -->
        <div v-else-if="!confirmed">
            <p class="text-sm text-muted">{{ $t('Scan this QR code with your authenticator app, then enter the 6-digit code it shows.') }}</p>
            <div class="mt-4 flex justify-center rounded-md border border-line bg-white p-4" v-html="qrCodeSvg" />
            <div class="mt-3 text-center text-xs text-muted">
                <p>{{ $t("Can't scan? Add it manually as a time-based key:") }}</p>
                <!-- Grouped for easier typing; spaces are ignored by authenticator apps. -->
                <code class="mt-2 inline-block bg-stone px-3 py-1.5 font-mono text-base tracking-widest text-ink select-all">{{ setupKey?.match(/.{1,4}/g)?.join(' ') }}</code>
                <p class="mt-2">{{ $t('Letters A–Z and digits 2–7 only: an “O” is always the letter O, never zero.') }}</p>
                <p class="mt-1">{{ $t('Code rejected? Make sure your phone sets its time automatically.') }}</p>
            </div>

            <form class="mt-6 space-y-4" novalidate @submit.prevent="confirm">
                <div>
                    <InputLabel for="code" :value="$t('Code')" />
                    <TextInput id="code" v-model="confirmForm.code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus />
                    <InputError :message="confirmForm.errors.code" />
                </div>
                <PrimaryButton :disabled="confirmForm.processing">{{ $t('Confirm') }}</PrimaryButton>
            </form>
        </div>

        <!-- Step 3: done -->
        <div v-else>
            <p class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                {{ $t('Two-factor authentication is on.') }}
            </p>

            <div v-if="recoveryCodes" class="mt-6">
                <h2 class="font-semibold">{{ $t('Recovery codes') }}</h2>
                <p class="mt-1 text-sm text-muted">
                    {{ $t("Store these somewhere safe. Each one lets you log in once if you lose your device. They won't be shown again.") }}
                </p>
                <ul class="mt-3 grid grid-cols-2 gap-2 rounded-md bg-gray-50 p-4 font-mono text-sm">
                    <li v-for="code in recoveryCodes" :key="code">{{ code }}</li>
                </ul>
            </div>

            <!-- Plain link: the admin panel is Blade, not an Inertia page. -->
            <a
                :href="continueUrl"
                class="mt-6 inline-flex w-full items-center justify-center rounded-md bg-accent px-4 py-2.5 font-semibold text-white hover:bg-accent-dark"
            >
                {{ $t('Continue') }}
            </a>
        </div>
    </AuthCard>
</template>
