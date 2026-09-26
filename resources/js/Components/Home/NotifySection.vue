<script setup>
import EmailSignupForm from '@/Components/Site/EmailSignupForm.vue';
</script>

<template>
    <section id="notify" class="scroll-mt-20 bg-accent text-white">
        <div class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-16 md:grid-cols-2 md:px-8">
            <div>
                <h2 class="font-serif text-3xl font-bold md:text-4xl">{{ $t('Be the first to know') }}</h2>
                <p class="mt-3 text-white/85">{{ $t('Get one email when entries open. No spam.') }}</p>
            </div>
            <EmailSignupForm list="notify" source="home" button-label="Notify me" dark />
        </div>
    </section>
</template>
