<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
});
</script>

<template>
    <PublicLayout>
        <div class="flex justify-center px-4 py-12 md:py-20">
            <div class="w-full max-w-md rounded-xl border border-line bg-white p-6 shadow-sm md:p-8">
                <h1 class="font-serif text-2xl font-bold">{{ $t(title) }}</h1>
                <p v-if="subtitle" class="mt-2 text-sm text-muted">{{ $t(subtitle) }}</p>
                <div class="mt-6">
                    <slot />
                </div>
            </div>
        </div>
    </PublicLayout>
</template>
