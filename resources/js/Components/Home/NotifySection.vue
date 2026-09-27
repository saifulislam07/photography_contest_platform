<script setup>
import EmailSignupForm from '@/Components/Site/EmailSignupForm.vue';
</script>

<template>
    <section id="notify" class="scroll-mt-20 border-y border-line bg-stone">
        <div class="container-page grid items-end gap-10 py-20 md:grid-cols-2 md:py-28">
            <div>
                <p class="eyebrow flex items-center gap-3 text-accent"><span class="h-px w-8 bg-current" aria-hidden="true"></span>{{ $t('Stay in the loop') }}</p>
                <h2 class="mt-3 font-serif text-4xl leading-[1.1] font-medium tracking-tight md:text-6xl">{{ $t('Be the first to know') }}</h2>
                <p class="mt-4 max-w-md text-lg text-muted">{{ $t('Get one email when entries open. No spam.') }}</p>
            </div>
            <EmailSignupForm list="notify" source="home" button-label="Notify me" />
        </div>
    </section>
</template>
