import '../css/app.css';

import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from 'ziggy-js';
import { i18n } from './i18n';

createInertiaApp({
    // The server builds the full title (with the site suffix) in SeoData; see Components/Seo.vue.
    title: (title) => title,
    resolve: (name) =>
        resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob('./Pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        const app = createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(i18n);

        // Error tracking, in its own chunk so builds without a DSN do not ship it.
        if (import.meta.env.VITE_SENTRY_DSN) {
            import('./sentry').then(({ initSentry }) => initSentry({ app }));
        }

        app.mount(el);
    },
    progress: {
        color: '#C8102E',
    },
});
