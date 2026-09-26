<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const closed = computed(() => page.props.edition?.phase === 'closed');
</script>

<template>
    <section class="bg-ink text-white">
        <div class="mx-auto max-w-7xl px-4 py-20 md:px-8 md:py-28">
            <p class="text-sm font-semibold tracking-widest text-white/70 uppercase">{{ $page.props.edition?.name }}</p>
            <h1 class="mt-4 font-serif text-4xl font-bold md:text-6xl">
                {{ closed ? $t('Entries are closed') : $t('Judging in progress') }}
            </h1>
            <p class="mt-6 max-w-2xl text-lg text-white/80">
                {{ $t('Thank you to everyone who entered. Our jury is reviewing every image blind — without names or any personal details.') }}
            </p>
        </div>
    </section>
</template>
