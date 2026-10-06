<script setup>
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

// Site-wide notice from Admin → Settings → Operations (App\Services\Operations\SiteBanner).
// Info and warning banners can be closed for the visit; critical ones stay.
const page = usePage();
const banner = computed(() => page.props.siteBanner);
const dismissedKey = 'site-banner-dismissed';

const fingerprint = computed(() => (banner.value ? `${banner.value.level}:${banner.value.message}` : null));
const dismissed = ref(read());

function read() {
    try {
        return sessionStorage.getItem(dismissedKey);
    } catch {
        return null;
    }
}

function dismiss() {
    dismissed.value = fingerprint.value;
    try {
        sessionStorage.setItem(dismissedKey, fingerprint.value);
    } catch {
        // Private mode: closes for this page only.
    }
}

watch(fingerprint, () => {
    dismissed.value = read();
});

const visible = computed(() => banner.value && (banner.value.level === 'critical' || dismissed.value !== fingerprint.value));

const tone = computed(() => ({
    info: 'bg-ink text-white',
    warning: 'bg-amber-300 text-ink',
    critical: 'bg-accent text-white',
})[banner.value?.level] ?? 'bg-ink text-white');
</script>

<template>
    <div v-if="visible" :class="tone" class="relative z-[65] px-10 py-2.5 text-center text-sm" :role="banner.level === 'info' ? 'status' : 'alert'">
        <span class="font-medium">{{ banner.message }}</span>
        <a v-if="banner.linkUrl" :href="banner.linkUrl" class="ml-2 whitespace-nowrap font-semibold underline underline-offset-2 hover:no-underline">
            {{ banner.linkLabel || $t('Read more') }}
        </a>
        <button
            v-if="banner.level !== 'critical'"
            type="button"
            class="absolute top-1/2 right-3 -translate-y-1/2 rounded-full p-1 opacity-70 hover:opacity-100"
            :aria-label="$t('Close')"
            @click="dismiss"
        >
            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" /></svg>
        </button>
    </div>
</template>
