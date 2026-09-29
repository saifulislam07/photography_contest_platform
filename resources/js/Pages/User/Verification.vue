<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import PhotoUploader from '@/Components/PhotoUploader.vue';
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDateTime } from '@/utils/dates';

// Proof for a shortlisted entry: RAW / original files, releases (Phase 17).
const props = defineProps({
    request: { type: Object, required: true },
    entry: { type: Object, required: true },
    files: { type: Array, required: true },
    rules: { type: Object, required: true },
});

const form = useForm({ notes: props.request.notes ?? '' });

function submit() {
    form.post(route('account.verification.submit', props.request.id), { preserveScroll: true });
}

function refreshFiles() {
    router.reload({ only: ['files'], preserveScroll: true });
}

const MB = 1024 * 1024;
const size = (bytes) => (bytes >= MB ? `${(bytes / MB).toFixed(1)} MB` : `${Math.round(bytes / 1024)} KB`);
</script>

<template>
    <UserLayout :title="$t('Verify your entry')">
        <div class="max-w-3xl space-y-6">
            <Link :href="route('account.entries.index')" class="text-sm text-muted hover:text-ink">&larr; {{ $t('My Entries') }}</Link>

            <section class="flex gap-4 rounded-xl border border-line bg-white p-5">
                <div class="size-24 shrink-0 bg-stone">
                    <img v-if="entry.thumb" :src="entry.thumb" alt="" class="size-full object-cover" />
                </div>
                <div class="min-w-0">
                    <p class="font-mono text-xs text-muted">{{ entry.code }} · {{ entry.category }}</p>
                    <h1 class="mt-1 font-serif text-2xl">{{ entry.title || $t('Untitled') }}</h1>
                    <p class="mt-1 text-sm">
                        <span class="font-medium">{{ request.statusLabel }}</span>
                        · {{ $t('due :date', { date: formatDateTime(request.dueAt, { timeZone: request.timezone, withZone: true }) }) }}
                    </p>
                </div>
            </section>

            <section class="rounded-xl border border-line bg-white p-5">
                <h2 class="font-semibold">{{ $t('Please send us') }}</h2>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">
                    <li v-for="item in request.items" :key="item">{{ item }}</li>
                </ul>
                <p v-if="request.message" class="mt-3 whitespace-pre-line border-l-2 border-line pl-3 text-sm text-muted">{{ request.message }}</p>
                <p class="mt-3 text-xs text-muted">{{ $t('Files go straight to our private storage and are seen only by the organisers. Large RAW files can take a while — you can pause and resume.') }}</p>
            </section>

            <section v-if="request.acceptsFiles" class="space-y-3">
                <PhotoUploader
                    :verification="{ requestId: request.id, extensions: rules.extensions, maxFileBytes: rules.maxFileBytes, maxFiles: rules.maxFiles }"
                    @processed="refreshFiles"
                />
            </section>

            <section v-if="files.length" class="rounded-xl border border-line bg-white p-5">
                <h2 class="font-semibold">{{ $t('Files received') }}</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    <li v-for="file in files" :key="file.id" class="flex justify-between gap-3 py-2">
                        <span class="truncate">{{ file.name }}</span>
                        <span class="shrink-0 text-muted">{{ size(file.size) }} · {{ file.status === 'ready' ? $t('received') : $t('processing…') }}</span>
                    </li>
                </ul>
            </section>

            <form v-if="request.acceptsFiles" class="space-y-3 rounded-xl border border-line bg-white p-5" novalidate @submit.prevent="submit">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">{{ $t('Notes for the organisers (optional)') }}</span>
                    <textarea v-model="form.notes" rows="4" maxlength="2000" class="w-full border border-line p-2 text-sm"></textarea>
                </label>
                <InputError :message="form.errors.files || form.errors.notes" />
                <button type="submit" class="btn bg-ink text-white hover:bg-accent" :disabled="form.processing || !files.some((f) => f.status === 'ready')">
                    {{ request.status === 'submitted' ? $t('Send again with the new files') : $t('Send for review') }}
                </button>
                <p v-if="request.submittedAt" class="text-xs text-muted">{{ $t('Last sent :date', { date: formatDateTime(request.submittedAt) }) }}</p>
            </form>

            <p v-else class="rounded-xl border border-line bg-white p-5 text-sm text-muted">{{ $t('This request is closed. If you have questions, contact us.') }}</p>
        </div>
    </UserLayout>
</template>
