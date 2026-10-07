# Build Plan — Phase Checklist

Source: `ফটোগ্রাফি কন্টেস্ট প্ল্যাটফর্ম — Claude Code ফেজ প্রম্পট.html`.
Tick a box only when the work is done and verified. Each phase ends with
`composer test && composer lint && composer analyse` green, then
`git commit -m "Phase N: <name>"` and `git push`.

Legend: `[x]` done · `[ ]` todo · `[~]` done with a documented deviation

---

## Phase 0 — Manual preparation
- [x] Fresh Laravel install (Laravel 13, no starter kit, MySQL, Pest)
- [x] `git init` + commit "Initial Laravel install"
- [x] `docs/` folder
- [x] `docs/plan.md` — build plan (drafted from the phase prompts)
- [x] `CLAUDE.md` — project conventions for Claude Code
- [x] `docs/design.md` — colours, fonts, spacing (draft, replace with real brand)
- [x] `docs/rules.md` — contest rules draft
- [x] GitHub remote `origin` configured and pushed

## Phase 1 — Stack setup
- [x] 1. Inertia v3 (Laravel adapter + Vue 3), Vite, Tailwind v4, Ziggy
- [x] 1. Layouts: PublicLayout, UserLayout, JudgeLayout; `/` → `Pages/Public/Home.vue`
- [~] 2. Admin panel: `admin::` Blade namespace, `app/Http/Controllers/Admin`, `routes/admin.php` (`/admin`, `admin.`), dashboard placeholder — *Admin-Kit path not provided, so a minimal Blade kit (`resources/views/admin`) stands in; swap it keeping the namespace*
- [x] 3. Spatie packages (permission, medialibrary, activitylog, backup, sluggable, sitemap, translatable, settings), Horizon, flysystem-aws-s3-v3, intervention/image — configs published, migrations run
- [x] 4. Redis for cache/session/queue (predis locally); Horizon supervisors `default, media, mail, payments`; Horizon gate placeholder
- [x] 5. Disks `s3_private`, `s3_public` (R2-compatible, env driven), `local` fallback
- [x] 6. `app/Actions`, `app/Services`, `app/Enums`, `app/Data` with README conventions
- [x] 7. Pint (laravel preset), Larastan level 6, Pest tests; composer scripts `test`, `lint`, `analyse`
- [x] 8. GitHub Actions CI (Pint --test, Larastan, Pest, Horizon smoke test; MySQL 8 + Redis services)
- [x] 9. `preventLazyLoading`, `preventSilentlyDiscardingAttributes`, `preventAccessingMissingAttributes` outside production
- [x] 10. Complete, commented `.env.example`
- [x] AC: `/` renders the Vue home page; `/admin` renders the admin dashboard (HTTP 200 both, feature-tested)
- [~] AC: a test job on `media` is processed (`php artisan app:queue-check media` ✔ with `queue:work`). `php artisan horizon` needs ext-pcntl, unavailable on Windows — verified by the Horizon step in CI instead
- [x] AC: `composer test`, `lint`, `analyse` pass locally
- [x] AC: CI workflow file is valid (YAML lint; first run on GitHub Actions)

## Phase 2 — Authentication, roles and permissions
- [x] 1. Fortify (headless) + Inertia pages: register, login, logout, email verification, forgot/reset, confirm password, 2FA challenge
- [x] 2. Registration: name, email, password, country (searchable select, `config/countries.php`, 249 ISO codes), terms checkbox (`terms_accepted_at`)
- [x] 3. Google login (Socialite) → `social_accounts`; links only when both Google and local email are verified; 2FA users still get the challenge
- [x] 4. Turnstile rule + `turnstile` middleware on register, forgot password, and login after 3 failed attempts per IP; skipped when `TURNSTILE_ENABLED=false`
- [x] 5. Roles + permission matrix (`config/roles.php`, 47 permissions) seeded by `RolesAndPermissionsSeeder`; new users get `photographer`
- [x] 6. `admin.area` (staff roles), `judge.area` (judge + super-admin), `Gate::before` super-admin bypass
- [x] 7. Mandatory 2FA for staff and judges (`two-factor.required` → `/user/two-factor-setup`)
- [x] 8. Rate limits on login, 2FA, registration, forgot password; login/logout/failed/2FA/verify/reset events in the `auth` activity log
- [x] 9. `php artisan app:create-super-admin`
- [x] 10. Horizon gate → super-admin
- [x] AC: feature tests — registration, verification, login, Google linking (mocked), role access to /admin and /judge, 2FA enforcement (63 tests)
- [x] AC: a photographer gets 403 on /admin and /judge
- [x] AC: test, lint, analyse pass
- Note: Google sign-ups have no terms acceptance yet — the Phase 7 `terms.accepted` middleware must catch them.
- Note: sponsor-viewer is not a staff role, so it has no /admin access; Phase 19 decides where its dashboard lives.

## Phase 3 — Editions and phase engine
- [x] 1. `EditionPhase` enum with `acceptsSubmissions()`, `isPublic()`, `label()` (+ `ordinal()`, `schedulable()`)
- [x] 2. `Edition` model (year unique, slug, IANA timezone, currency, cached `current_phase`, settings JSON → `EditionSettings` DTO, soft deletes); single active edition enforced by `ActivateEdition` with row locks
- [x] 3. `EditionPhaseWindow` (`edition_phases`, UTC `starts_at`); `SaveEditionPhaseWindows` enforces enum order + strictly increasing dates, input in edition timezone
- [x] 4. `CurrentEdition` service (cached as scalars, busted by model events), `current_edition()` helper, shared Inertia prop `edition` (name, year, phase, next phase + ISO UTC time, timezone)
- [x] 5. `editions:sync-phase` scheduled every minute; fires `EditionPhaseChanged` and logs on change only
- [x] 6. Forced phase with who/when/reason, shown in admin; scheduler never overrides it until cleared
- [x] 7. `CloneEdition`: settings + windows shifted one year at the same local wall-clock time; `copyRelatedRecords()` extension point for Phases 4/10/19
- [x] 8. Admin: editions list, create/edit (+settings), timeline editor (edition timezone + live "your time" preview), activate, clone, force/clear, delete — `can:editions.*` per route; activity log
- [x] AC: time-travel tests — Dhaka and New York (DST) boundaries, full lifecycle, forced phase, single-active rule, clone shifting (DST + 29 Feb)
- [x] AC: Inertia shared props contain the current phase
- [x] AC: all checks pass (115 tests)
- Note: tests now serialize the array cache (`CACHE_ARRAY_SERIALIZE`) — Laravel 13 refuses to unserialize cached objects, which crashed the site in the real app but not in tests.

## Phase 4 — Categories, rules and prizes
- [x] 1. `CategoryType` (single, series) and `ColorMode` (any, monochrome) enums
- [x] 2. `Category`: translatable name/description/rules, slug unique per edition, entry + file rules, AI/youth flags, cover image (medialibrary, conversions on the `media` queue), sort order, active flag
- [x] 3. `Prize`: category or overall, translatable title/description, rank, cash in minor units + currency, `sponsor_id` column (FK in Phase 19), sort order
- [x] 4. `CategoryUploadRules` value object (MIME, size, long edge, image count, `toArray()` for the browser) — unit tested
- [x] 5. Admin under `/admin/editions/{edition}/…` (scoped bindings): categories CRUD with drag-to-sort (SortableJS), prizes CRUD grouped by category; HTML sanitized on every save by `App\Services\HtmlSanitizer` (symfony/html-sanitizer, allow-list)
- [x] 6. `CloneEdition` copies categories (with translations and cover) and prizes, remapping category ids
- [x] 7. `PublicCategories` service: active categories of the current edition with prizes by rank, overall prizes, lookup by slug
- [x] AC: tests — series needs min/max (and max ≥ min), clone copies categories and prizes, sanitization strips scripts/handlers/`javascript:` (174 tests total)
- [x] AC: all checks pass
- Note: prizes use the `categories.*` permissions (the matrix has no separate prizes area).
- Note: rich text is a plain HTML textarea until Phase 5 adds the self-hosted editor.

## Phase 5 — CMS, site settings and SEO
- [x] 1. Localisation: enabled locales in `config/contest.php`, `SetLocale` middleware (?lang, session, Accept-Language), `lang/{locale}.json` shared to Vue as `$t()`, DB content via spatie/translatable, `<LocaleSwitcher>` hidden while one locale; existing Vue strings wrapped in `$t()`
- [x] 2. Settings (spatie/laravel-settings): `GeneralSettings`, `SeoSettings`, `BrandingSettings` (colours → CSS variables) with admin forms and uploads (no SVG)
- [x] 3. `Page` (translatable title/body/meta, template, OG image, published, footer, order) served at `/{slug}` via route fallback; seeded About, Rules, Fees & Deadlines, Terms, Privacy, Refund Policy, Contact
- [x] 4. `Post` (draft / scheduled / published, cover, author, meta) and `Faq` (question, answer, group, order)
- [x] 5. Admin CRUD for pages, posts, FAQs (drag-sort) with self-hosted Trix editor (npm) and image upload into medialibrary; HTML sanitized on save
- [x] 6. SEO: `SeoData` DTO + `seo()` manager on every Inertia response, `<Seo>` Vue component, server-rendered head tags in the Blade root — trade-off and recommendation in `docs/seo.md`
- [x] 7. `sitemap:generate` daily at 03:00; dynamic `/robots.txt` blocking everything outside production
- [x] AC: tests — settings save/load, page publishing visibility (incl. staff preview), sitemap has published items only, robots blocks non-production (226 tests)
- [x] AC: all checks pass
- Note: the settings cache stays off (serialized objects vs Laravel 13 cache hardening).
- Note: `TrimStrings` skips `title_suffix` so its leading separator space survives.

## Phase 6 — Public website
- [x] 1. Design tokens from `docs/design.md`, mobile-first, accessible (skip link, keyboard menu, native `<details>` FAQ, AA contrast, alt text), lazy images with width/height and `srcset`
- [x] 2. PublicLayout: logo, main nav + mobile menu, phase-aware CTA (Get notified / Enter now / Results coming / See winners), footer with CMS pages, social links, newsletter signup, locale switcher
- [x] 3. Home sections chosen per phase from `config/home.php` (no nested ifs); `HomeSections` loads only the data those sections need
- [x] 4. Pages: Categories (list + detail with rules, prizes, upload requirements), Prizes, Jury, Fees & Deadlines (timeline table, fee slot for Phase 10), FAQ (grouped, searchable), Contact, News, CMS pages (Rules, About, Terms, Privacy, Refund Policy)
- [x] 5. `JuryMember` (translatable title/bio, photo with srcset) + admin CRUD with drag-sort
- [x] 6. `NotifyRequest` and `NewsletterSubscriber` with double opt-in (hashed tokens), signed unsubscribe link (GET confirms, POST unsubscribes)
- [x] 7. Contact form: stored, emailed to support (Reply-To sender), Turnstile, rate limited (3 per 10 min per IP); admin inbox
- [x] 8. `<Countdown>` in the visitor's timezone with the edition timezone in the tooltip
- [x] 9. `<SponsorStrip>` + shared `sponsors` prop slot; no `/sponsors` route until Phase 19
- [x] AC: tests — sections per phase (all 9), notify-me / newsletter double opt-in, contact throttling (283 tests)
- [x] AC: every page has its own SEO title/description (tested)
- [x] AC: 360 / 768 / 1440 px — no horizontal overflow on 10 pages × 3 widths (Chrome DevTools emulation), screenshots reviewed
- [x] AC: all checks pass
- Note: fixed a production-build bug — Rolldown bundled `@inertiajs/vue3` twice, so Vue pages crashed in the browser (present since Inertia pages existed; `npm run dev` hid it). `vite.config.js` now groups Inertia/Vue into one chunk and CI runs `npm run check:bundle`.

## Phase 7 — User panel and profile
- [x] 1. UserLayout: sidebar on desktop, bottom nav (+ "More") on mobile — Dashboard, My Entries, Cart, Payments, Results, Certificates, Profile, Settings; unbuilt sections show "coming soon" (`/account/{section}`)
- [x] 2. `Profile` (1:1): display name, city, bio, website, Instagram (normalised), avatar (medialibrary), date of birth, phone; completeness indicator + checklist
- [x] 3. Dashboard: edition + phase, countdown, key dates, entry counts (zeros; ENTRIES SLOT for Phase 9/11A), phase-based CTA, verify-email and profile nudges
- [x] 4. Settings: name/email (email change → unverified + new link), password (current password required), optional 2FA for photographers (staff/judges cannot disable), notification preferences (marketing, reminders, results) as JSON with defaults
- [x] 5. `TermsVersion` (immutable once published) + `TermsAcceptance` (IP, user agent); registration accepts all current versions; `terms.accepted` gates the user panel (also catches Google sign-ups); admin drafts → publish; public `/terms`, `/privacy`, `/rules` show the latest version with date and history (CMS page fallback)
- [x] 6. Profile, account, password, preferences and terms changes logged to activitylog (DOB/phone values never logged)
- [x] AC: tests — profile update, email re-verification, terms re-acceptance gate, notification preferences (334 tests)
- [x] AC: all checks pass; panel pages browser-checked (no console errors, no overflow at 360/768/1440)
- Note: `country` stays on `users` (registration field, used by Phase 9 rules); the profile form edits it there.
- Note: logins now land on `/account` (Fortify home).

## Phase 8A — Direct-to-storage multipart uploads
- [x] 1. `Upload` (UUID key, status enum, `attached_at` for Phase 9); keys `originals/{year}/{user}/{uuid}.{ext}` — never the file name
- [x] 2. API (`auth` + `verified` + `submissions.open`, rate limited, owner-only → 404): create (checks `CategoryUploadRules`, per-user pending cap), sign part (15 min), list parts, complete (verifies stored size = declared, queues stub `ProcessUpload` on `media`), abort; `MultipartStorage` interface with `S3MultipartStorage` and `FakeMultipartStorage`
- [x] 3. `<PhotoUploader>`: Uppy **5** + `@uppy/aws-s3` multipart against our endpoints, per-file progress, pause/resume, retry, remove, browser pre-check of type/size/long edge, v-model of Upload ids, Golden Retriever resume after reload (IndexedDB store sized from the category limit)
- [x] 4. `uploads:cleanup` hourly: abort pending > 24 h, delete unattached ready > 30 days and rejected/failed > 7 days (configurable)
- [x] 5. `docs/storage.md`: R2 CORS JSON (exposes `ETag`), lifecycle rule, retention settings, local dev (R2 dev bucket or SeaweedFS)
- [x] AC: tests with mocked S3 — create, sign, list, complete, abort, ownership, rule rejection, size mismatch, rate limit, cleanup (364 tests)
- [x] AC: manual test automated in headless Chrome against a real S3 API (SeaweedFS): 50 MB JPEG on a 3 MB/s throttle, page reloaded at 36 % → resumed at 42 % with 0 new creates, 1 ListParts, finished; stored size = declared
- [x] AC: all checks pass
- Note: Uppy pinned to 5.x — Uppy 6's aws-s3 plugin signs in the browser and creates/completes uploads directly, which would bypass our server-side rule checks and size verification.
- Note: MinIO's community server is archived (downloads return 410); docs recommend an R2 dev bucket or SeaweedFS.
- Note: `/account/uploads/test` is a LOCAL-ONLY test bench; Phase 9 removes it.

## Phase 8B — Image processing pipeline
- [x] 1. `ProcessUpload` on `media` (3 tries, backoff 30 s/2 min/10 min, 600 s timeout): temp download → real MIME + true size vs category rules (rejects with reasons; decompression-bomb guard) → monochrome flag → sha256 → EXIF/XMP summary (GPS presence only) → 64-bit dHash in `image_hashes` → thumb 400 / preview 2400 (private) / public 1600 watermarked, metadata stripped, UUID keys → `ready` + `UploadProcessed`
- [x] 2. `DuplicateDetector`: exact (sha256) and near (MySQL `BIT_COUNT` Hamming ≤ config) matches within the edition → `upload_duplicates` (distance, exact, same_user); flags only
- [x] 3. `PrivateMediaUrls`: signed 10-minute URLs for thumb/preview after an access check (owner, staff with `entries.view`; judges come in Phase 16)
- [x] 4. `<PhotoUploader>` polls until ready/rejected and shows the thumbnail or the reason; v-model only contains ready uploads
- [x] 5. Admin → Settings → Watermark (PNG, position, opacity, scale)
- [x] AC: fixture tests — valid JPEG, too small, PNG disguised as JPEG, non-image, monochrome flag, EXIF extraction with GPS absent from every derivative, near and exact duplicates, watermark on public only (390 tests)
- [x] AC: no derivative key contains the original file name (tested)
- [x] AC: all checks pass; end-to-end on real S3 (SeaweedFS) + Redis worker + browser: processed in 3 s, signed thumbnail rendered, private bucket 403 without signature
- [~] sRGB conversion: GD cannot convert ICC profiles — non-sRGB originals are detected and flagged (`needs_srgb_conversion`); true conversion needs Imagick on the queue servers (Phase 20). See docs/storage.md.
- Note: fixed shutter-speed extraction (1/250 s was rounded to 0).

## Phase 8C — Polish: design, admin and demo data (from note.md)
- [x] Public site redesign — editorial gallery, light theme (docs/design.md updated)
- [x] Admin redesign — icon sidebar, top bar, stat cards, tables; toasts; SweetAlert2 confirms; dashboard widgets
- [x] Settings: SMTP (with test email), Google Analytics + site verification, storage status/test, sitemap status/regenerate
- [x] DemoSeeder — realistic editions, categories with photos, prizes, jury, photographers, posts, FAQs, subscribers, messages
- [x] Screenshots reviewed at 360 / 768 / 1440; all checks pass

## Phase 9 — Entry builder and cart
- [x] Entry, EntryImage, rules Action, Cart/CartItem, CartSummary, stepper UI, My Entries, Cart page
- [x] AC: rule tests, cart state tests, code uniqueness, series reorder

## Phase 10 — Pricing and coupons
- [x] Money VO, FeeTier, PriceCalculator, Coupon + reservations, admin, cart breakdown
- [x] AC: exhaustive PriceCalculator unit tests

## Phase 11A — Orders, payment core and SSLCommerz
- [x] Order/OrderItem/Payment, Checkout Action, gateway interface + manager, SSLCommerz, idempotent completion, reconciliation, checkout UI
- [~] AC: faked HTTP tests (done); sandbox end-to-end needs SSLCommerz sandbox credentials — the same flow was verified end-to-end in a browser with the test gateway

## Phase 11B — bKash, international gateway, refunds and invoices
- [x] bKash, international driver (documented skeleton + real webhook signatures; fake driver locally), refunds, invoices + credit notes, emails, admin orders
- [x] AC: token refresh, webhook signature, refunds, invoice numbering under concurrency (multi-process test)

## Phase 12 — Email templates and notifications
- [x] EmailTemplate + TemplateMailable, admin editor, reminders, abandoned cart, announcements, EmailLog, bounces (Postmark + Mailgun), unsubscribe
- [x] AC: rendering, reminder de-dup, suppression, unsubscribe tests

## Phase 13 — Admin: entries, users and finance
- [x] Dashboard widgets, entries table + moderation, duplicate queue, users + impersonation, finance reports, activity log viewer
- [x] AC: permission, moderation, impersonation, export tests

## Phase 14 — Legal and privacy compliance
- [x] Cookie consent, data export, deletion/anonymisation, age + guardian consent, retention, privacy requests admin
- [x] AC: consent, export, deletion paths, guardian flow, age range tests

## Phase 15 — Judging setup
- [x] Judge, JudgingRound, round entries, assignments generator, conflicts, admin UI, emails
- [x] AC: balanced K-assignment, conflicts, state transitions

## Phase 16 — Judging interface
- [x] JudgeLayout, blind resource + test helper, keyboard viewer, scoring API, ranking, chair view
- [x] AC: blind-contract tests, access isolation, keyboard-only scoring of 200 entries (automated headless-browser run on the demo)

## Phase 17 — Score aggregation, advancement and verification
- [x] ScoreAggregator, round results, Advance Action, verification requests, appeals, CSV export
- [x] AC: aggregation unit tests, advancement, verification, appeals

## Phase 18 — Results, awards and certificates
- [x] EntryResult, Award, publishing checklist + embargo, results emails, certificates + /verify, prize payouts
- [x] AC: embargo, checklist, verification page, encrypted payouts

## Phase 19 — Sponsors
- [x] Sponsor, SponsorTier, EditionSponsor, FK on prizes, placements, click/impression tracking, sponsor-viewer dashboard
- [x] AC: placements, click counting, data isolation

## Phase 20 — Hardening, observability and deployment
- [x] Security headers + nonce CSP (report-uri → Sentry), HSTS, secure cookies, Cloudflare trusted proxies; route review in `docs/security-review.md` with regression tests; per-route rate-limit counters (load-test finding)
- [x] Sentry for Laravel and Vue (release from `RELEASE`, PII scrubbing), `/health` (DB, Redis, queue lag, storage, Horizon, scheduler heartbeat), Horizon long-wait alerts (mail/Slack)
- [x] Backups: daily DB dump to the R2 backup bucket, 30 days, monitor + failure alerts; `backup:restore-test` (also a CI step)
- [x] Performance: index migration from an EXPLAIN review of heavy pages, settings cache, Inertia once-props, OPcache ini, `optimize` on deploy, duplicate-flag cap
- [~] Deployment: zero-downtime `deploy/deploy.sh` + `rollback.sh`, Nginx, PHP-FPM, Supervisor, cron, Horizon worker counts — *written for a manual Ubuntu server (paste into Forge/Ploi); not deployed yet, the user deploys later*
- [x] k6 deadline-night script, fixture generator and `loadtest:prepare` (`tests/load`); `docs/runbook.md`
- [x] Admin → Operations: pause payment methods (started payments still verified), site-wide banner, health and backup status
- [x] AC: CSP does not break any page — browser console checked on public, auth, account, admin (incl. email/certificate previews, Trix, Horizon), judge and sponsor pages, with Turnstile and the GA loader on
- [~] AC: restore from backup tested — *locally (plain and encrypted archive) and on every CI run; no staging server yet*
- [~] AC: load test results recorded — *developer-machine runs in `docs/load-test-results.md` (found the shared throttle counter); the staging capacity run is still to do*

## Phase 21 — Winners gallery, archive and press kit
- [x] `/winners`, `/winners/{year}`, `/winners/{year}/{category}`, `/winners/{year}/entry/{code}` — published editions only; CSS justified grid, keyboard lightbox, award badges, citations, series as a sequence with the statement
- [x] Gallery images after publishing (`BuildShowcase`, `gallery:build`): responsive WebP, winners unwatermarked (setting), press JPEGs up to 4000 px
- [x] Profile → Public display (default on, explained); hidden and deleted photographers never named
- [x] `/archive` with covers and winners/finalists/categories/jury counts; dynamic 1200 × 630 share images per entry; sitemap
- [x] Press: releases (posts tagged `press`), `PressAsset` press kit, access requests approved by staff, emailed personal link, short-lived signed downloads; 24-month retention
- [x] Home page and menu show real winners (`config/home.php`); `docs/gallery.md`
- [x] AC: tests — embargo, profile visibility, press downloads need approval (and expiry, revocation, signatures)
- [~] AC: Lighthouse performance 90+ on the gallery page (mobile) — *measured locally behind an HTTP/2 + gzip proxy like production: gallery 90–99, category 92–97, entry 98–99, archive 97–98 (`docs/gallery.md`); confirm on staging behind Cloudflare*

## Phase 22 — People's Choice public voting
- [x] `PublicVotingRound` (shortlisted / finalists / hand-picked pool snapshot, dates, votes per voter and category, live counts and photographer names off by default, linked prize); opens only when every judging round of its entries is finalized (`JudgingGuard`)
- [x] Public pages `/vote/{round}` and `/vote/{round}/{code}`: uncropped grid in a stable shuffled order, anonymous until the results (unless the round allows it), vote form, share links; menu link and home band while open
- [x] Email + Turnstile → confirmation link (a button, safe from mail scanners) → counted; salted round-scoped hashes of email, IP, network and user agent — no plain email or IP; one vote per address and category (aliases normalised, enforced by a unique slot index)
- [x] Anti-fraud: disposable domains (`config/voting.php`), per-IP and per-address limits, cluster flags (same IP, network, bursts, repeated or missing user agent), Fraud review screen to void / keep / restore with a reason, all logged
- [x] Results from confirmed, non-voided votes; People's Choice prize given from the ranking via `Award` (also after publishing: winner emailed, payout opened); jury screen cannot assign it; not blocking the publishing checklist
- [x] Pool photographers emailed their share link when the vote starts (`voting:sync` for later starts, closes expired votes, rescans); retention purge; `docs/voting.md`, DemoSeeder vote with clusters
- [x] AC: tests — unconfirmed votes not counted, duplicate prevention, disposable domains blocked, voiding recalculates results, cannot open before judging is finalized
- [x] AC: all checks pass — 891 tests, Pint, Larastan level 6; public pages checked in the browser at 1440 and 360 px

## Phase 23 — Reports and analytics
- [x] Nightly `stats:build` (02:30, `--days`, `--full`, on-demand rebuild): `daily_edition_stats` per local day and dimension (total, country, category, coupon, gateway, source, campaign — registrations, visitors, entries created, orders, paid entries, revenue per currency, discounts, refunds) and `edition_stats` (funnel, paying and returning users, countries, visitors); dashboards never scan raw tables
- [x] Admin → Analytics (`reports.view`): cumulative paid entries vs earlier editions by days before the deadline, server-rendered SVG charts, entries by country (table + map), funnel, revenue by currency and gateway, coupon performance, entries per paying entrant, returning-entrant rate
- [x] Attribution: UTM / referrer of the first visit, held in the session until cookie consent, `first_touch` cookie with analytics consent only, saved on the account at registration (email or Google); registrations and revenue by source and campaign
- [x] Unique visitors per day without own cookies (hashed per-day cache keys) → `daily_visitors`
- [x] Sponsor report (page + PDF) with edition totals: visitors, entries, countries
- [x] CSV per section (`reports.export`, formula-safe, logged); `docs/analytics.md`, DemoSeeder history
- [x] AC: tests for the aggregate calculations against seeded data (known season: totals, local days, countries, coupons, gateways, categories, sources, funnel, returning rate, cumulative alignment, idempotent rebuilds, no raw-table queries)
- [x] AC: dashboard under 1 second with 50k entries seeded — automated test (≈ 0.1 s measured)
- [x] AC: all checks pass — 909 tests, Pint, Larastan level 6; dashboard checked in the browser with the demo data

## Phase 24 — Marketing tools
- [x] Newsletter campaigns (Markdown, segments: subscribers, last edition's entrants not back yet, unpaid carts, countries, categories entered); sandboxed preview, test send, schedule / send now (`campaigns:send`), batches on the throttled mail queue, one send per address; opt-outs and suppression at queue and send time; stats from `email_logs.campaign_id` (sent, bounced, skipped, unsubscribed via the campaign link) — open tracking deliberately not used
- [x] Referrals: personal code and `/r/{code}`, welcome coupon for the new account, reward coupon for the referrer only after the first paid order (real money); personal coupons (`coupons.user_id`); self-referral checks (same mailbox, IP hashes, private domain, payer identity); *Invite friends* in the panel, admin list and settings
- [x] Ambassadors: `ambassador` role, `/a/{code}` page with portrait and quote, optional discount, dashboard of sign-ups, paying entrants and paid entries; admin management
- [x] Share cards 1080 × 1080 and 1200 × 630 ("I entered", result, winner) on the media queue from the watermarked public image and site colours; download and share in the panel; removed when an entry leaves the running; `docs/marketing.md`, DemoSeeder data
- [x] AC: tests — segment queries, opt-out respected (queue and send time), referral reward only after paid, self-referral blocked, share cards respect the embargo
- [x] AC: all checks pass — full suite, Pint, Larastan level 6; pages checked in the browser

---

## Per-phase personal checklist
- [ ] `composer test`, `composer lint`, `composer analyse` green
- [ ] Feature tried in the browser (mobile width too)
- [ ] Payment/judging code read line by line
- [ ] New variables added to `.env.example`
- [ ] `git commit -m "Phase N: ..."` and push
