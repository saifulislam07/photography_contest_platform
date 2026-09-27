<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const closed = computed(() => page.props.edition?.phase === 'closed');
</script>

<template>
    <section class="border-b border-line">
        <div class="container-page py-24 md:py-40">
            <p class="eyebrow flex items-center gap-3 text-accent">
                <span class="size-1.5 animate-pulse rounded-full bg-accent" aria-hidden="true"></span>{{ $page.props.edition?.name }}
            </p>
            <h1 class="mt-5 max-w-5xl font-serif text-5xl leading-[1.02] font-medium tracking-tight md:text-8xl">
                {{ closed ? $t('Entries are closed') : $t('Judging in progress') }}
            </h1>
            <p class="mt-8 max-w-2xl text-lg text-muted md:text-xl">
                {{ $t('Thank you to everyone who entered. Our jury is reviewing every image blind — without names or any personal details.') }}
            </p>
        </div>
    </section>
</template>
