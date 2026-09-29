<script setup>
import UserLayout from '@/Layouts/UserLayout.vue';
import { formatDate } from '@/utils/dates';

defineProps({ certificates: { type: Array, required: true } });
</script>

<template>
    <UserLayout :title="$t('Certificates')">
        <div v-if="!certificates.length" class="border border-dashed border-line bg-white p-10 text-center">
            <p class="font-serif text-2xl">{{ $t('No certificates yet') }}</p>
            <p class="mt-2 text-muted">{{ $t('Certificates are issued when the results are published.') }}</p>
        </div>

        <div v-else class="grid gap-4 sm:grid-cols-2">
            <article v-for="certificate in certificates" :key="certificate.id" class="flex flex-col border-t-4 border-accent bg-white p-5">
                <p class="eyebrow text-accent">{{ certificate.typeLabel }}</p>
                <h2 class="mt-2 font-serif text-xl">{{ certificate.entryTitle || $t('Untitled') }}</h2>
                <p class="text-sm text-muted">{{ certificate.edition }} · {{ certificate.category }}</p>
                <p v-if="certificate.award" class="mt-2 text-sm font-medium">{{ certificate.award }}</p>
                <p class="mt-3 text-xs text-muted">
                    {{ $t('Issued :date', { date: formatDate(certificate.issuedAt) }) }} · <span class="font-mono">{{ certificate.code }}</span>
                </p>
                <div class="mt-4 flex flex-wrap gap-4 text-sm">
                    <a :href="certificate.download" class="btn bg-ink text-white hover:bg-accent">{{ $t('Download PDF') }}</a>
                    <a :href="certificate.verify" target="_blank" rel="noopener" class="self-center underline underline-offset-4 hover:text-accent">{{ $t('Public check page') }}</a>
                </div>
            </article>
        </div>
    </UserLayout>
</template>
