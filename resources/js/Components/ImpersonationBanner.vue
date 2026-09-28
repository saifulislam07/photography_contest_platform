<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Shown on every page while staff are logged in as this user (App\Services\Impersonation).
const page = usePage();
const impersonation = computed(() => page.props.impersonation);

function stop() {
    router.post(impersonation.value.stopUrl);
}
</script>

<template>
    <div
        v-if="impersonation"
        class="sticky top-0 z-[70] flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-amber-400 px-4 py-2 text-center text-sm font-medium text-ink"
        role="alert"
    >
        <span>{{ $t('You are viewing the site as :name (logged in by :by). Everything you do is logged.', { name: page.props.auth.user?.name, by: impersonation.by }) }}</span>
        <button type="button" class="rounded-full bg-ink px-3 py-1 text-xs font-semibold text-white hover:bg-black" @click="stop">
            {{ $t('Back to admin') }}
        </button>
    </div>
</template>
