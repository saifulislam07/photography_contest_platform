{{--
    Google Analytics 4 (admin → Settings → Analytics). With require_consent the tag
    loads only after the visitor accepted analytics cookies: the Phase 14 cookie
    banner sets `cookie_consent` to a value containing "analytics". GA4's enhanced
    measurement records Inertia navigations through history changes.
--}}
@php($analytics = app(\App\Settings\AnalyticsSettings::class))
@if ($analytics->enabled() && ! request()->is('admin', 'admin/*', 'judge', 'judge/*'))
    <script>
        (function () {
            var requireConsent = @json($analytics->require_consent);
            if (requireConsent && !/(?:^|;\s*)cookie_consent=[^;]*analytics/.test(document.cookie)) return;
            var id = @json($analytics->ga_measurement_id);
            var s = document.createElement('script');
            s.async = true;
            s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
            document.head.appendChild(s);
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { dataLayer.push(arguments); };
            gtag('js', new Date());
            gtag('config', id, { anonymize_ip: true });
        })();
    </script>
@endif
