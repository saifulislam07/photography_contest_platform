{{--
    Google Analytics 4 (admin → Settings → Analytics). With require_consent the tag
    loads only after the visitor accepted analytics cookies in the cookie banner
    (cookie `cookie_consent=v1.necessary.analytics…`, App\Services\Privacy\CookieConsentManager).
    The banner calls window.loadAnalytics() right after consent, without a reload.
    GA4's enhanced measurement records Inertia navigations through history changes.
--}}
@php($analytics = app(\App\Settings\AnalyticsSettings::class))
@if ($analytics->enabled() && ! request()->is('admin', 'admin/*', 'judge', 'judge/*'))
    <script @nonce>
        (function () {
            var id = @json($analytics->ga_measurement_id);
            var requireConsent = @json($analytics->require_consent);
            var loaded = false;

            function consented() {
                var match = document.cookie.match(/(?:^|;\s*)cookie_consent=([^;]*)/);
                if (!match) return false;
                var parts = decodeURIComponent(match[1]).split('.');
                return parts[0] === 'v1' && parts.indexOf('analytics') !== -1;
            }

            window.loadAnalytics = function () {
                if (loaded || (requireConsent && !consented())) return;
                loaded = true;
                var s = document.createElement('script');
                s.async = true;
                s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(id);
                document.head.appendChild(s);
                window.dataLayer = window.dataLayer || [];
                window.gtag = function () { dataLayer.push(arguments); };
                gtag('js', new Date());
                gtag('config', id, { anonymize_ip: true });
            };

            window.loadAnalytics();
        })();
    </script>
@endif
