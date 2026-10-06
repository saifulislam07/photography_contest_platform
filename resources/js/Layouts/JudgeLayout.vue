<script setup>
import ImpersonationBanner from '@/Components/ImpersonationBanner.vue';
import SiteBanner from '@/Components/SiteBanner.vue';
import Seo from '@/Components/Seo.vue';
</script>

<template>
    <Seo />
    <ImpersonationBanner />
    <SiteBanner />
    <!-- Neutral grey, minimal chrome so nothing competes with the photograph (Phase 16). -->
    <div class="flex min-h-screen flex-col bg-judge-bg text-neutral-200">
        <header class="border-b border-white/10">
            <slot name="header">
                <div class="flex items-center justify-between px-4 py-3 text-sm">
                    <span class="font-medium">{{ $t('Judging') }}</span>
                </div>
            </slot>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-white/10">
            <slot name="footer" />
        </footer>
    </div>
</template>
