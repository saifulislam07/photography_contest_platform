// Browser error tracking (Phase 20). Loaded only when VITE_SENTRY_DSN is set at build time;
// deploy/deploy.sh sets VITE_SENTRY_RELEASE to the git commit so errors map to a release.
import * as Sentry from '@sentry/vue';

// Path segments after these words are tokens (guardian consent, opt-in confirmation …).
const TOKEN_PATHS = /\/(guardian-consent|confirm|unsubscribe|verify|reset-password|email\/verify)\/[^/?#]+/gi;
const SENSITIVE_PARAMS = /(token|signature|code|email|expires)=[^&#]*/gi;

export function scrubUrl(url) {
    return typeof url === 'string'
        ? url.replace(TOKEN_PATHS, '/$1/[Filtered]').replace(SENSITIVE_PARAMS, '$1=[Filtered]')
        : url;
}

function scrubEvent(event) {
    // Only the user id may leave the browser.
    event.user = event.user?.id ? { id: event.user.id } : undefined;
    if (event.request) {
        event.request.url = scrubUrl(event.request.url);
        delete event.request.cookies;
        delete event.request.headers;
        delete event.request.data;
    }
    for (const crumb of event.breadcrumbs ?? []) {
        if (crumb.data?.url) crumb.data.url = scrubUrl(crumb.data.url);
        if (crumb.data?.from) crumb.data.from = scrubUrl(crumb.data.from);
        if (crumb.data?.to) crumb.data.to = scrubUrl(crumb.data.to);
    }
    return event;
}

export function initSentry({ app = undefined } = {}) {
    const tracesSampleRate = Number(import.meta.env.VITE_SENTRY_TRACES_SAMPLE_RATE ?? 0);

    Sentry.init({
        app,
        dsn: import.meta.env.VITE_SENTRY_DSN,
        release: import.meta.env.VITE_SENTRY_RELEASE || undefined,
        environment: import.meta.env.VITE_SENTRY_ENVIRONMENT || undefined,
        sendDefaultPii: false,
        integrations: tracesSampleRate > 0 ? [Sentry.browserTracingIntegration()] : [],
        tracesSampleRate,
        // Form inputs are never recorded; console breadcrumbs could hold user data.
        beforeBreadcrumb: (crumb) => (crumb.category === 'console' || crumb.category === 'ui.input' ? null : crumb),
        beforeSend: scrubEvent,
        beforeSendTransaction: scrubEvent,
    });
}
