<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';

// Public certificate check — the QR code on every certificate links here.
defineProps({ certificate: { type: Object, required: true } });
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-2xl px-5 py-20 md:py-28">
            <p class="eyebrow text-muted">{{ $t('Certificate check') }}</p>

            <div v-if="certificate.valid" class="mt-6 border-l-2 border-emerald-600 bg-emerald-50 px-5 py-4 text-emerald-900">
                <p class="font-semibold">{{ $t('This certificate is genuine.') }}</p>
                <p class="mt-1 text-sm">{{ $t('It was issued by the organisers and matches our records.') }}</p>
            </div>
            <div v-else class="mt-6 border-l-2 border-red-600 bg-red-50 px-5 py-4 text-red-900">
                <p class="font-semibold">{{ $t('This certificate has been withdrawn.') }}</p>
                <p class="mt-1 text-sm">{{ $t('It is no longer valid.') }}</p>
            </div>

            <h1 class="mt-10 font-serif text-4xl font-medium tracking-tight md:text-5xl">{{ certificate.name }}</h1>
            <p class="mt-3 text-lg text-muted">{{ certificate.type }} · {{ certificate.edition }}</p>

            <dl class="mt-10 divide-y divide-line border-y border-line">
                <div class="flex flex-wrap justify-between gap-2 py-3">
                    <dt class="text-muted">{{ $t('Photograph') }}</dt>
                    <dd class="font-serif text-lg">“{{ certificate.entryTitle }}”</dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2 py-3">
                    <dt class="text-muted">{{ $t('Category') }}</dt>
                    <dd>{{ certificate.category }}</dd>
                </div>
                <div v-if="certificate.award" class="flex flex-wrap justify-between gap-2 py-3">
                    <dt class="text-muted">{{ $t('Award') }}</dt>
                    <dd class="font-medium">{{ certificate.award }}</dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2 py-3">
                    <dt class="text-muted">{{ $t('Issued') }}</dt>
                    <dd>{{ certificate.issuedAt }}</dd>
                </div>
                <div class="flex flex-wrap justify-between gap-2 py-3">
                    <dt class="text-muted">{{ $t('Certificate number') }}</dt>
                    <dd class="font-mono">{{ certificate.code }}</dd>
                </div>
            </dl>
        </section>
    </PublicLayout>
</template>
