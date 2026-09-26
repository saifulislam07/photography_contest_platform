# SEO and meta tags

## How it works

1. A controller describes the page: `seo()->title('About')->description($text)->image($url)`.
   `App\Services\SeoManager` fills the gaps from **SeoSettings** (title suffix, default description,
   default share image) and **GeneralSettings** (site name), and builds an `App\Data\SeoData`.
2. `HandleInertiaRequests` shares it as the `seo` prop on every Inertia response. It is resolved
   after the controller runs, so the controller's `seo()` calls are included.
3. **First load (crawlers, link previews):** the Blade root (`resources/views/app.blade.php`) renders
   `partials/seo-head.blade.php`: `<title>`, description, robots, canonical, Open Graph, Twitter card
   and hreflang tags, each marked `data-inertia="<key>"`.
4. **Client-side navigation:** `resources/js/Components/Seo.vue` (included by every layout) renders the
   same tags through Inertia's `<Head>` with matching `head-key`s. Inertia matches them by key and
   replaces the server tags in place, so there are never duplicates.

Robots: `noindex, nofollow` whenever `APP_ENV` is not `production`, and on auth pages and CMS previews.
`/robots.txt` is dynamic (`RobotsController`) and blocks everything outside production.
`sitemap:generate` writes `public/sitemap.xml` every day at 03:00.

## Decision: Blade head tags, not Inertia SSR

| | Inertia SSR (Node renders the Vue page) | Blade head tags (chosen) |
|---|---|---|
| Meta tags visible to crawlers | Yes | Yes |
| Page body visible without JS | Yes | No (body renders client-side) |
| Extra production infrastructure | A long-running Node SSR process (`php artisan inertia:start-ssr`) under Supervisor, which also needs monitoring and restarts on deploy | None |
| Failure modes | SSR crashes or leaks memory; Node and browser code must stay SSR-safe (no `window` at import time, e.g. Uppy, Turnstile) | None beyond normal PHP |
| Performance | Faster first contentful paint | First paint waits for JS |
| Effort | Every component must be SSR-safe; separate SSR build | Already done |

**Recommendation: Blade head tags now.** What matters for a contest site's SEO and social sharing
(titles, descriptions, OG images for winners and posts) is fully covered. Google renders JavaScript
for page content, and we avoid running and monitoring an extra Node process through the deadline
rush. If Lighthouse/SEO audits later show a real need (Phase 21 winners gallery), enable Inertia SSR
then — the `seo` prop and `<Seo>` component work unchanged with SSR.
