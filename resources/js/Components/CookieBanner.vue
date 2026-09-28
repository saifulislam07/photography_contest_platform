<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

// Cookie consent (App\Services\Privacy\CookieConsentManager). Shown until the visitor
// chooses; reopened with window.dispatchEvent(new Event('open-cookie-settings')).
const page = usePage();
const consent = computed(() => page.props.cookieConsent); // null = not chosen yet
const reopened = ref(false);
const customizing = ref(false);
const saving = ref(false);
const choice = reactive({ analytics: false, marketing: false });

const visible = computed(() => reopened.value || consent.value === null);

function open() {
    choice.analytics = consent.value?.includes('analytics') ?? false;
    choice.marketing = consent.value?.includes('marketing') ?? false;
    customizing.value = true;
    reopened.value = true;
}

function save(analytics, marketing) {
    saving.value = true;
    router.post(route('cookie-consent.store'), { analytics, marketing }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            reopened.value = false;
            customizing.value = false;
            if (analytics) window.loadAnalytics?.();
            window.dispatchEvent(new CustomEvent('cookie-consent-changed', { detail: { analytics, marketing } }));
        },
        onFinish: () => { saving.value = false; },
    });
}

onMounted(() => window.addEventListener('open-cookie-settings', open));
onBeforeUnmount(() => window.removeEventListener('open-cookie-settings', open));
</script>

<template>
    <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="translate-y-4 opacity-0"
        leave-active-class="transition duration-150 ease-in"
        leave-to-class="translate-y-4 opacity-0"
    >
        <section
            v-if="visible"
            class="fixed inset-x-3 bottom-24 z-[65] mx-auto max-w-xl border border-line bg-white p-5 shadow-2xl md:inset-x-auto md:bottom-6 md:left-6 md:p-6"
            role="dialog"
            aria-labelledby="cookie-title"
            aria-live="polite"
        >
            <h2 id="cookie-title" class="font-serif text-xl font-semibold">{{ $t('Cookies') }}</h2>
            <p class="mt-2 text-sm leading-relaxed text-muted">
                {{ $t('We use necessary cookies to run the site. With your permission we also use analytics cookies to understand how the site is used, and marketing cookies to measure our campaigns.') }}
            </p>

            <fieldset v-if="customizing" class="mt-4 space-y-3 text-sm">
                <legend class="sr-only">{{ $t('Cookie categories') }}</legend>
                <label class="flex items-start gap-3 opacity-70">
                    <input type="checkbox" checked disabled class="mt-0.5" />
                    <span><strong>{{ $t('Necessary') }}</strong> — {{ $t('sign-in, security and your cookie choice. Always on.') }}</span>
                </label>
                <label class="flex items-start gap-3">
                    <input v-model="choice.analytics" type="checkbox" class="mt-0.5 accent-ink" />
                    <span><strong>{{ $t('Analytics') }}</strong> — {{ $t('anonymous visit statistics (Google Analytics).') }}</span>
                </label>
                <label class="flex items-start gap-3">
                    <input v-model="choice.marketing" type="checkbox" class="mt-0.5 accent-ink" />
                    <span><strong>{{ $t('Marketing') }}</strong> — {{ $t('measuring our advertising campaigns.') }}</span>
                </label>
            </fieldset>

            <div class="mt-5 flex flex-wrap gap-2">
                <template v-if="customizing">
                    <button type="button" class="btn bg-ink text-white hover:bg-accent" :disabled="saving" @click="save(choice.analytics, choice.marketing)">
                        {{ $t('Save choices') }}
                    </button>
                </template>
                <template v-else>
                    <button type="button" class="btn bg-ink text-white hover:bg-accent" :disabled="saving" @click="save(true, true)">{{ $t('Accept all') }}</button>
                    <button type="button" class="btn border border-ink hover:bg-ink hover:text-white" :disabled="saving" @click="save(false, false)">{{ $t('Necessary only') }}</button>
                    <button type="button" class="btn text-muted underline-offset-4 hover:underline" @click="customizing = true">{{ $t('Customise') }}</button>
                </template>
            </div>
        </section>
    </Transition>
</template>
