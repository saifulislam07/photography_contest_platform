<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { trans } from '@/i18n';
import { formatDateTime } from '@/utils/dates';

const props = defineProps({
    account: { type: Object, required: true },
    notifications: { type: Object, required: true },
    twoFactor: { type: Object, required: true },
    privacy: { type: Object, required: true },
});

const accountForm = useForm({ name: props.account.name, email: props.account.email });
const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' });
const notificationForm = useForm({ ...props.notifications });
const disableTwoFactor = useForm({});

const notificationOptions = [
    { key: 'reminders', label: 'Deadline reminders', hint: 'Before prices rise and before entries close.' },
    { key: 'results', label: 'Results', hint: 'When results for your entries are published.' },
    { key: 'marketing', label: 'News and offers', hint: 'Occasional contest news, new editions and special offers.' },
];

function saveAccount() {
    accountForm.put(route('user-profile-information.update'), { errorBag: 'updateProfileInformation', preserveScroll: true });
}

function savePassword() {
    passwordForm.put(route('user-password.update'), {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onFinish: () => passwordForm.reset(),
    });
}

function saveNotifications() {
    notificationForm.put(route('account.settings.notifications'), { preserveScroll: true });
}

// Your data (Phase 14): export, cookie choices, account deletion.
const exportForm = useForm({});
const deletionForm = useForm({ password: '' });

function requestExport() {
    exportForm.post(route('account.privacy.export'), { preserveScroll: true });
}

function requestDeletion() {
    if (confirm(trans('Delete your account? You have :days days to change your mind.', { days: props.privacy.graceDays }))) {
        deletionForm.post(route('account.privacy.deletion'), { preserveScroll: true, onFinish: () => deletionForm.reset() });
    }
}

function cancelDeletion() {
    router.delete(route('account.privacy.deletion.cancel'), { preserveScroll: true });
}

function openCookieSettings() {
    window.dispatchEvent(new Event('open-cookie-settings'));
}

function turnOffTwoFactor() {
    if (confirm(trans('Turn off two-factor authentication?'))) {
        disableTwoFactor.delete(route('two-factor.disable'), { preserveScroll: true });
    }
}
</script>

<template>
    <UserLayout :title="$t('Settings')">
        <div class="max-w-2xl space-y-6">
            <form class="space-y-4 rounded-xl border border-line bg-white p-5" novalidate @submit.prevent="saveAccount">
                <h2 class="font-semibold">{{ $t('Account') }}</h2>
                <div>
                    <InputLabel for="name" :value="$t('Name')" />
                    <TextInput id="name" v-model="accountForm.name" autocomplete="name" required />
                    <InputError :message="accountForm.errors.name" />
                </div>
                <div>
                    <InputLabel for="email" :value="$t('Email')" />
                    <TextInput id="email" v-model="accountForm.email" type="email" autocomplete="email" required />
                    <p class="mt-1 text-xs text-muted">{{ $t('If you change your email we will send a new verification link.') }}</p>
                    <p v-if="!account.emailVerified" class="mt-1 text-xs text-amber-800">{{ $t('Your email address is not verified yet.') }}</p>
                    <InputError :message="accountForm.errors.email" />
                </div>
                <div class="max-w-xs"><PrimaryButton :disabled="accountForm.processing">{{ $t('Save') }}</PrimaryButton></div>
            </form>

            <form class="space-y-4 rounded-xl border border-line bg-white p-5" novalidate @submit.prevent="savePassword">
                <h2 class="font-semibold">{{ $t('Password') }}</h2>
                <!-- Lets password managers save the new password against the right account. -->
                <input type="text" name="username" autocomplete="username" :value="account.email" class="hidden" readonly tabindex="-1" aria-hidden="true" />
                <div>
                    <InputLabel for="current_password" :value="$t('Current password')" />
                    <TextInput id="current_password" v-model="passwordForm.current_password" type="password" autocomplete="current-password" />
                    <InputError :message="passwordForm.errors.current_password" />
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <InputLabel for="password" :value="$t('New password')" />
                        <TextInput id="password" v-model="passwordForm.password" type="password" autocomplete="new-password" />
                        <InputError :message="passwordForm.errors.password" />
                    </div>
                    <div>
                        <InputLabel for="password_confirmation" :value="$t('Confirm new password')" />
                        <TextInput id="password_confirmation" v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" />
                    </div>
                </div>
                <div class="max-w-xs"><PrimaryButton :disabled="passwordForm.processing">{{ $t('Change password') }}</PrimaryButton></div>
            </form>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="font-semibold">{{ $t('Two-factor authentication') }}</h2>
                <p class="mt-2 text-sm text-muted">
                    {{ twoFactor.enabled ? $t('On. You are asked for a code from your authenticator app when you log in.') : $t('Add a second step to your login with an authenticator app.') }}
                </p>
                <div class="mt-4 flex flex-wrap gap-3 text-sm">
                    <Link v-if="!twoFactor.enabled" :href="route('two-factor.setup')" class="rounded-md bg-ink px-4 py-2 font-medium text-white">{{ $t('Set up') }}</Link>
                    <button v-else-if="!twoFactor.required" type="button" class="rounded-md border border-line px-4 py-2" :disabled="disableTwoFactor.processing" @click="turnOffTwoFactor">
                        {{ $t('Turn off') }}
                    </button>
                    <p v-else class="text-muted">{{ $t('Required for your role — it cannot be turned off.') }}</p>
                </div>
            </section>

            <form class="space-y-4 rounded-xl border border-line bg-white p-5" @submit.prevent="saveNotifications">
                <h2 class="font-semibold">{{ $t('Email preferences') }}</h2>
                <p class="text-sm text-muted">{{ $t('Receipts, verification and account emails are always sent.') }}</p>
                <label v-for="option in notificationOptions" :key="option.key" class="flex items-start gap-3 text-sm">
                    <input v-model="notificationForm[option.key]" type="checkbox" class="mt-0.5 rounded border-line text-accent" />
                    <span>
                        <span class="font-medium">{{ $t(option.label) }}</span>
                        <span class="block text-muted">{{ $t(option.hint) }}</span>
                    </span>
                </label>
                <div class="max-w-xs"><PrimaryButton :disabled="notificationForm.processing">{{ $t('Save preferences') }}</PrimaryButton></div>
            </form>

            <section class="space-y-4 rounded-xl border border-line bg-white p-5">
                <h2 class="font-semibold">{{ $t('Your data') }}</h2>
                <div>
                    <p class="text-sm text-muted">{{ $t('Download a copy of your account, entries, orders and consents, with links to your original photos. We email you when it is ready.') }}</p>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <button type="button" class="rounded-md border border-ink px-4 py-2 text-sm font-medium hover:bg-ink hover:text-white" :disabled="exportForm.processing" @click="requestExport">
                            {{ $t('Request my data') }}
                        </button>
                        <button type="button" class="text-sm text-muted underline-offset-4 hover:text-ink hover:underline" @click="openCookieSettings">{{ $t('Cookie settings') }}</button>
                    </div>
                    <InputError :message="exportForm.errors.export" />
                    <ul v-if="privacy.exports.length" class="mt-3 divide-y divide-line border-y border-line text-sm">
                        <li v-for="item in privacy.exports" :key="item.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                            <span>{{ formatDateTime(item.requestedAt) }} · <span class="text-muted">{{ item.statusLabel }}</span></span>
                            <a v-if="item.downloadUrl" :href="item.downloadUrl" class="font-medium text-accent hover:underline">
                                {{ $t('Download (until :date)', { date: formatDateTime(item.expiresAt) }) }}
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="border-t border-line pt-4">
                    <h3 class="text-sm font-semibold">{{ $t('Delete account') }}</h3>
                    <div v-if="privacy.deletionScheduledFor" class="mt-2 border-l-2 border-amber-500 bg-amber-50 px-3 py-3 text-sm text-amber-950">
                        <p>{{ $t('Your account will be deleted on :date.', { date: formatDateTime(privacy.deletionScheduledFor) }) }}</p>
                        <button type="button" class="mt-2 font-medium underline" @click="cancelDeletion">{{ $t('Cancel the deletion') }}</button>
                    </div>
                    <form v-else class="mt-2 space-y-3" novalidate @submit.prevent="requestDeletion">
                        <p class="text-sm text-muted">
                            {{ $t('Your account is deleted after :days days, and you can cancel until then. If you have paid entry fees we keep your orders, invoices and submitted entries without your name or contact details, as our privacy policy explains.', { days: privacy.graceDays }) }}
                        </p>
                        <div class="max-w-xs">
                            <InputLabel for="delete_password" :value="$t('Confirm with your password')" />
                            <TextInput id="delete_password" v-model="deletionForm.password" type="password" autocomplete="current-password" />
                            <InputError :message="deletionForm.errors.password" />
                        </div>
                        <button type="submit" class="rounded-md border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50" :disabled="deletionForm.processing || !deletionForm.password">
                            {{ $t('Delete my account') }}
                        </button>
                    </form>
                </div>
            </section>
        </div>
    </UserLayout>
</template>
