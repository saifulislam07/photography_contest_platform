# Photography Contest Platform — Build Plan

> Draft reconstructed from the phase prompts. Replace with the original plan
> document if you have it; keep section numbers stable because prompts refer to them.

## 1. Product
A yearly international photography contest. Each **edition** (one per year) runs
through phases: draft → announced → early_bird → regular → late → closed →
judging → results → archived. The phase drives the public site, prices and what
users can do.

## 2. Audiences
- **Photographers** — register, build single or series entries, pay, see results, get certificates.
- **Judges** — score entries blind (no identity, EXIF or order data ever reaches them).
- **Staff** — super-admin, contest-manager, finance, support.
- **Sponsors** — sponsor-viewer dashboard with their own exposure stats.
- **Public / press** — site, winners gallery, press kit, People's Choice voting.

## 3. Stack
- Laravel 13, PHP 8.4, MySQL 8, Redis (cache, session, queue), Horizon.
- Public site, user panel and judge area: Inertia.js + Vue 3 + Tailwind + Ziggy.
- Admin panel: Blade (`admin::` namespace), controllers in `App\Http\Controllers\Admin`.
- Storage: Cloudflare R2 via S3 driver — `s3_private` (originals, judge previews), `s3_public` (watermarked).
- Spatie: permission, medialibrary, activitylog, backup, sluggable, sitemap, translatable, settings.
- Quality: Pest, Pint, Larastan level 6, GitHub Actions.

## 4. External services (see `.env.example`)
MySQL, Redis, Cloudflare R2, SMTP/transactional mail provider, Sentry, Google OAuth,
Cloudflare Turnstile, SSLCommerz, bKash, an international card gateway.

## 5. Queues
| Queue | Use |
|---|---|
| `default` | general work |
| `media` | image processing, derivatives, certificates, share cards |
| `mail` | all outgoing mail (rate limited) |
| `payments` | gateway verification, reconciliation, invoices |

## 6. Phases
See `docs/PHASES.md` for the checklist of phases 0–24.

## 7. CLAUDE.md template
See the root `CLAUDE.md`.

## 8. Non-negotiables
- Blind judging: judge endpoints never expose user identity, EXIF, filenames, orders or upload ids.
- Money is integer minor units; the order completion path is idempotent and row-locked.
- Results are embargoed until published — nowhere (API, emails, share cards) may leak them.
- File bytes never pass through PHP on upload (direct multipart to R2).
- GPS coordinates are never stored or exposed.
