<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Cloudflare Turnstile. Renders nothing when disabled (TURNSTILE_ENABLED=false).
const model = defineModel({ type: String, default: '' });
const page = usePage();
const enabled = page.props.turnstile?.enabled;
const container = ref(null);
let widgetId = null;

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';

function loadScript() {
    if (window.turnstile) return Promise.resolve();
    window.__turnstileLoading ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = SCRIPT_SRC;
        script.async = true;
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
    });
    return window.__turnstileLoading;
}

onMounted(async () => {
    if (!enabled) return;
    await loadScript();
    widgetId = window.turnstile.render(container.value, {
        sitekey: page.props.turnstile.siteKey,
        callback: (token) => (model.value = token),
        'expired-callback': () => (model.value = ''),
        'error-callback': () => (model.value = ''),
    });
});

onBeforeUnmount(() => {
    if (widgetId !== null) window.turnstile?.remove(widgetId);
});

defineExpose({
    reset: () => {
        model.value = '';
        if (widgetId !== null) window.turnstile?.reset(widgetId);
    },
});
</script>

<template>
    <div v-if="enabled" ref="container" class="min-h-[65px]" />
</template>
