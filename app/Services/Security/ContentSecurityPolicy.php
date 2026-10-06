<?php

namespace App\Services\Security;

use App\Settings\AnalyticsSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;

/**
 * Builds the Content-Security-Policy for a request.
 *
 * Scripts need the per-request nonce (Vite tags, @routes and the few inline scripts
 * carry it via @nonce); no inline handlers or eval. Styles allow 'unsafe-inline' because
 * Vue `:style` bindings, SweetAlert2 and Trix write style attributes/tags at runtime.
 * Hosts come from config: storage disks (uploads PUT to presigned URLs, photos), Sentry,
 * Turnstile, Google Analytics (only when configured) and the Vite dev server when hot.
 */
class ContentSecurityPolicy
{
    private const TURNSTILE = 'https://challenges.cloudflare.com';

    private const GOOGLE_ANALYTICS = [
        'https://*.google-analytics.com',
        'https://*.analytics.google.com',
        'https://*.googletagmanager.com',
    ];

    public function __construct(private readonly AnalyticsSettings $analytics)
    {
        //
    }

    public function headerName(): string
    {
        return config('security.csp.report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
    }

    public function build(Request $request, string $nonce): string
    {
        $storage = $this->storageOrigins();
        $dev = $this->viteDevOrigins();
        $analytics = $this->analytics->enabled() && ! $request->is('admin', 'admin/*', 'judge', 'judge/*');
        $horizon = $request->is(trim((string) config('horizon.path', 'horizon'), '/').'*');
        $extra = (array) config('security.csp.extra', []);

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => [
                "'self'", "'nonce-{$nonce}'",
                self::TURNSTILE,
                ...($analytics ? ['https://www.googletagmanager.com'] : []),
                // Horizon's dashboard compiles its Vue templates in the browser.
                ...($horizon ? ["'unsafe-eval'"] : []),
                ...$dev['http'],
                ...($extra['script-src'] ?? []),
            ],
            'style-src' => ["'self'", "'unsafe-inline'", ...($horizon ? ['https://fonts.bunny.net'] : []), ...$dev['http']],
            'img-src' => ["'self'", 'data:', 'blob:', ...$storage, ...($analytics ? self::GOOGLE_ANALYTICS : []), ...$dev['http'], ...($extra['img-src'] ?? [])],
            'media-src' => ["'self'", 'blob:', ...$storage],
            'font-src' => ["'self'", 'data:', ...($horizon ? ['https://fonts.bunny.net'] : []), ...$dev['http']],
            'connect-src' => [
                "'self'",
                ...$storage,
                ...$this->sentryOrigin(),
                ...($analytics ? self::GOOGLE_ANALYTICS : []),
                ...$dev['http'], ...$dev['ws'],
                ...($extra['connect-src'] ?? []),
            ],
            'frame-src' => ["'self'", self::TURNSTILE, ...($extra['frame-src'] ?? [])],
            'worker-src' => ["'self'", 'blob:'],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'", ...(array) config('security.csp.form_action', [])],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ];

        $policy = [];
        foreach ($directives as $name => $sources) {
            $policy[] = $name.' '.implode(' ', array_values(array_unique($sources)));
        }

        if (app()->isProduction()) {
            $policy[] = 'upgrade-insecure-requests';
        }

        if ($reportUri = $this->reportUri()) {
            $policy[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $policy);
    }

    /**
     * Origins of the disks that serve photos and receive browser uploads.
     *
     * @return list<string>
     */
    public function storageOrigins(): array
    {
        $origins = [$this->origin((string) config('app.url'))];

        $disks = array_unique(array_filter([
            config('uploads.disk'),
            config('uploads.public_disk'),
            config('media-library.disk_name'),
        ]));

        foreach ($disks as $disk) {
            /** @var array<string, mixed> $config */
            $config = (array) config("filesystems.disks.{$disk}", []);

            $origins[] = $this->origin((string) ($config['url'] ?? ''));

            if (($config['driver'] ?? null) === 's3' && filled($config['endpoint'] ?? null)) {
                $endpoint = $this->origin((string) $config['endpoint']);
                $origins[] = $endpoint;

                // Virtual-hosted style URLs put the bucket in the host name.
                if (! ($config['use_path_style_endpoint'] ?? false) && $endpoint && filled($config['bucket'] ?? null)) {
                    $origins[] = preg_replace('#^(https?://)#', '$1'.$config['bucket'].'.', $endpoint);
                }
            }
        }

        return array_values(array_unique(array_filter($origins)));
    }

    /**
     * Sentry's security endpoint for the browser DSN, unless CSP_REPORT_URI is set.
     */
    public function reportUri(): ?string
    {
        if (filled($uri = config('security.csp.report_uri'))) {
            return (string) $uri;
        }

        $dsn = $this->parseDsn();

        return $dsn ? "{$dsn['origin']}/api/{$dsn['project']}/security/?sentry_key={$dsn['key']}" : null;
    }

    /**
     * @return list<string>
     */
    private function sentryOrigin(): array
    {
        $dsn = $this->parseDsn();

        return $dsn ? [$dsn['origin']] : [];
    }

    /**
     * @return array{origin: string, key: string, project: string}|null
     */
    private function parseDsn(): ?array
    {
        $parts = parse_url((string) config('security.csp.sentry_dsn'));

        if (! is_array($parts) || empty($parts['host']) || empty($parts['user']) || empty($parts['path'])) {
            return null;
        }

        $origin = ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        return ['origin' => $origin, 'key' => $parts['user'], 'project' => trim($parts['path'], '/')];
    }

    /**
     * The Vite dev server (public/hot) while `npm run dev` runs.
     *
     * @return array{http: list<string>, ws: list<string>}
     */
    private function viteDevOrigins(): array
    {
        if (app()->isProduction() || ! Vite::isRunningHot()) {
            return ['http' => [], 'ws' => []];
        }

        $origin = $this->origin(trim((string) @file_get_contents(Vite::hotFile())));

        if ($origin === null) {
            return ['http' => [], 'ws' => []];
        }

        return ['http' => [$origin], 'ws' => [preg_replace('#^http#', 'ws', $origin)]];
    }

    private function origin(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return null;
        }

        $host = str_contains($parts['host'], ':') && ! str_starts_with($parts['host'], '[') ? "[{$parts['host']}]" : $parts['host'];

        return $parts['scheme'].'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
