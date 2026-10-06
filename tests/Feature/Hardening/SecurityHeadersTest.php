<?php

use App\Services\Security\ContentSecurityPolicy;
use App\Settings\AnalyticsSettings;
use Illuminate\Http\Request;

/*
 * Phase 20: security headers and the Content-Security-Policy.
 */

function cspDirectives(string $header): array
{
    $directives = [];
    foreach (array_filter(array_map('trim', explode(';', $header))) as $part) {
        $tokens = preg_split('/\s+/', $part);
        $directives[array_shift($tokens)] = $tokens;
    }

    return $directives;
}

it('sends the security headers and a nonce-based CSP on public pages', function () {
    $response = $this->get('/')->assertOk();

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
        ->assertHeaderMissing('Strict-Transport-Security'); // not production, not HTTPS

    $csp = cspDirectives((string) $response->headers->get('Content-Security-Policy'));

    expect($csp['default-src'])->toBe(["'self'"])
        ->and($csp['object-src'])->toBe(["'none'"])
        ->and($csp['frame-ancestors'])->toBe(["'self'"])
        ->and($csp['script-src'])->not->toContain("'unsafe-inline'")
        ->and($csp['script-src'])->not->toContain("'unsafe-eval'")
        ->and($csp['script-src'])->toContain('https://challenges.cloudflare.com');

    // Every inline script on the page (Ziggy's @routes) carries the policy's nonce.
    $nonce = collect($csp['script-src'])->first(fn ($source) => str_starts_with($source, "'nonce-"));
    expect($nonce)->not->toBeNull();
    $nonce = substr($nonce, 7, -1);

    preg_match_all('/<script(?![^>]*type="application\/json")([^>]*)>/', $response->getContent(), $scripts);
    expect($scripts[1])->not->toBeEmpty();
    foreach ($scripts[1] as $attributes) {
        expect($attributes)->toContain('nonce="'.$nonce.'"');
    }
});

it('uses a new nonce for every request', function () {
    $first = $this->get('/')->headers->get('Content-Security-Policy');
    $second = $this->get('/')->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

it('allows the storage hosts, Sentry and the payment form targets', function () {
    config([
        'uploads.disk' => 's3_private',
        'uploads.public_disk' => 's3_public',
        'filesystems.disks.s3_private.endpoint' => 'https://acc.r2.cloudflarestorage.com',
        'filesystems.disks.s3_public.url' => 'https://images.example.com/photos',
        'security.csp.sentry_dsn' => 'https://abc123@o42.ingest.sentry.io/7',
        'security.csp.report_uri' => null,
    ]);

    $csp = cspDirectives(app(ContentSecurityPolicy::class)->build(Request::create('/'), 'n0nce'));

    expect($csp['connect-src'])->toContain('https://acc.r2.cloudflarestorage.com', 'https://o42.ingest.sentry.io')
        ->and($csp['img-src'])->toContain('https://images.example.com', 'https://acc.r2.cloudflarestorage.com', 'blob:', 'data:')
        ->and($csp['form-action'])->toContain("'self'", 'https://securepay.sslcommerz.com')
        ->and($csp['report-uri'])->toBe(['https://o42.ingest.sentry.io/api/7/security/?sentry_key=abc123']);
});

it('adds Google Analytics hosts only when analytics is configured, and never in the admin', function () {
    $policy = app(ContentSecurityPolicy::class);
    expect($policy->build(Request::create('/'), 'n'))->not->toContain('googletagmanager');

    $settings = app(AnalyticsSettings::class);
    $settings->ga_measurement_id = 'G-TEST123';
    $settings->save();

    expect($policy->build(Request::create('/'), 'n'))->toContain('https://www.googletagmanager.com')
        ->and($policy->build(Request::create('/admin/entries'), 'n'))->not->toContain('googletagmanager');
});

it('relaxes the policy only for the Horizon dashboard', function () {
    $policy = app(ContentSecurityPolicy::class);

    expect($policy->build(Request::create('/horizon/dashboard'), 'n'))->toContain("'unsafe-eval'")
        ->and($policy->build(Request::create('/account'), 'n'))->not->toContain("'unsafe-eval'");
});

it('can report violations only', function () {
    config(['security.csp.report_only' => true]);

    $this->get('/')
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('Content-Security-Policy-Report-Only');
});

it('sends HSTS on HTTPS in production only', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
});

it('trusts Cloudflare as a proxy when configured', function () {
    config(['security.trusted_proxies' => 'cloudflare']);

    $ip = null;
    app('router')->get('/_ip', function (Request $request) use (&$ip) {
        $ip = $request->ip();

        return 'ok';
    });

    $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->get('/_ip')->assertOk();
    expect($ip)->toBe('203.0.113.7');

    // A request that does not come from Cloudflare cannot spoof its address.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->get('/_ip')->assertOk();
    expect($ip)->toBe('198.51.100.20');
});
