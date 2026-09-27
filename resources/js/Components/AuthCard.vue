<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <PublicLayout>
        <div class="flex justify-center px-5 py-14 md:py-24">
            <div class="w-full max-w-md border-t-2 border-ink bg-white p-6 shadow-[0_20px_60px_-30px_rgb(0_0_0/0.25)] md:p-10">
                <h1 class="font-serif text-3xl font-medium tracking-tight">{{ $t(title) }}</h1>
                <p v-if="subtitle" class="mt-2 text-sm text-muted">{{ $t(subtitle) }}</p>
                <div class="mt-6">
                    <slot />
                </div>
            </div>
        </div>
    </PublicLayout>
</template>
