# Security review (Phase 20)

Reviewed 2026-10-06 against the code at the Phase 20 commit; routes updated for Phase 21. Re-run the route part
whenever routes change: `tests/Feature/Hardening/RouteSecurityTest.php` fails when a new
guest-facing write route has no rate limit or a new admin route has no permission check.

## 1. HTTP headers

`App\Http\Middleware\SecurityHeaders` (global, so error pages get it too) sends:

| Header | Value |
|---|---|
| `Content-Security-Policy` | built per request by `App\Services\Security\ContentSecurityPolicy` (below) |
| `Strict-Transport-Security` | `max-age=31536000` on HTTPS in production (`HSTS_*` in `.env`; preload off until the domain is final) |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `SAMEORIGIN` (plus CSP `frame-ancestors 'self'`) |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), browsing-topics=()` |
| `Cross-Origin-Opener-Policy` | `same-origin` |

### Content-Security-Policy

| Directive | Sources | Why |
|---|---|---|
| `default-src` | `'self'` | |
| `script-src` | `'self'`, per-request nonce, `challenges.cloudflare.com`, `www.googletagmanager.com` (only when GA4 is configured, never in admin/judge) | Vite tags, Ziggy `@routes`, the GA loader, the admin sidebar script, the payment auto-submit form and the certificate preview carry the nonce (`@nonce` Blade directive). No `'unsafe-inline'`, no `'unsafe-eval'`. |
| `style-src` | `'self' 'unsafe-inline'` | Vue `:style` bindings, SweetAlert2 and Trix write styles at runtime. Styles cannot run code. |
| `img-src` / `media-src` | `'self' data: blob:` + `APP_URL` + every storage disk in use (R2 endpoint, public CDN URL) + GA hosts when on | photos, signed previews, uploader previews (`blob:`) |
| `connect-src` | `'self'` + storage disks + Sentry ingest host + GA hosts when on | browser → R2 multipart `PUT`, error reports |
| `frame-src` | `'self'`, Turnstile | certificate/email previews, the Turnstile widget |
| `form-action` | `'self'`, SSLCommerz sandbox and live | the payment redirect page posts to the gateway |
| `object-src` / `base-uri` | `'none'` / `'self'` | |
| `report-uri` | `CSP_REPORT_URI`, or Sentry's security endpoint derived from the DSN | violations show up in Sentry |

- Horizon's dashboard (`/horizon`, super-admins only) compiles its Vue templates in the browser,
  so that path alone also gets `'unsafe-eval'` and Bunny Fonts.
- Laravel's debug error page (local only) is sent without a CSP.
- `CSP_REPORT_ONLY=true` switches to report-only — use it for a day after adding any third-party script.
- Inline event handlers are not allowed: the four `onchange="this.form.submit()"` selects became
  `data-autosubmit` (handled in `resources/js/admin/ui.js`).

Checked in a browser on every page type (public, auth, account, judge, sponsor, admin, Horizon,
error pages) with the console open: no violations. See `docs/PHASES.md` → Phase 20.

## 2. Sessions, cookies, proxies

- Sessions in Redis, `HttpOnly`, `SameSite=Lax`, `Secure` by default when `APP_ENV=production`.
- CSRF on every web form; exempt only `payments/*` (gateways post back; every result is verified
  server-side with the gateway), `webhooks/mail/*` (secret-authenticated), signed one-click
  unsubscribes and the sponsor impression beacon (counts only).
- Client IP: Nginx's `real_ip` module restores it from Cloudflare (`deploy/nginx/cloudflare-real-ip.conf`).
  Without Nginx in between, `TRUSTED_PROXIES=cloudflare` trusts only Cloudflare's ranges. **Every
  per-IP rate limit depends on this** — without it all visitors share Cloudflare's addresses.
- Staff and judges must use 2FA (`two-factor.required`); photographers may.

## 3. Routes

Legend: *Login / area* = authentication and area middleware; *Permission* = `can:` gate
(super-admins pass every gate); *Rate limit* = `throttle:` (named limiters in
`AppServiceProvider` / `FortifyServiceProvider`).

### Summary by area

| Area | Who | Authorization | Rate limits | Notes |
|---|---|---|---|---|
| Public site | anyone | — | every write (contact, notify, newsletter, cookie consent, locale, guardian consent, certificate check) | Turnstile on forms that send mail |
| Winners gallery, archive, share images (Phase 21) | anyone | only editions with published results; photographers named only with their consent | share images 120/min (rendered once, then cached) | `WinnersGallery` is the single source; tests cover the embargo |
| Press area (Phase 21) | anyone; downloads: approved press | access request reviewed by `press.manage`; every download is a signed URL valid for minutes **and** checks the request is still approved | request 5/min + Turnstile, downloads 60/min | files stay on private disks; downloads logged |
| People's Choice voting (Phase 22) | anyone | votes count only after the emailed link is confirmed (a POST button, so mail scanners cannot confirm); draft and not-started rounds are 404; admin: `voting.view` / `voting.manage`, the prize also needs `results.manage` | vote requests 5/min + 40/h per IP + Turnstile, 4 confirmation emails per address and hour, confirm 20/min | no plain email or IP stored — round-scoped HMAC hashes (`VOTING_HASH_KEY`); one vote per address and category enforced by a unique index; disposable domains blocked; clusters flagged for review; voids logged with a reason |
| Marketing (Phase 24) | staff with `marketing.view` / `marketing.manage`; referral and ambassador links: anyone; panel pages: the account itself | campaign preview in a sandboxed `srcdoc` frame; personal coupons rejected as "not found" for others; share-card downloads check owner and embargo | test send and schedule 10/min, referral link 30/min | campaign audiences re-checked against opt-outs and suppression at send time; each address claimed once per campaign; self-referral heuristics on hashed IPs, domains and payer identity |
| Analytics (Phase 23) | staff with `reports.view`; CSV `reports.export` | reads aggregate tables only | CSV 30/min, rebuild 3/min | CSV cells starting with `= + - @` are escaped; downloads logged |
| Authentication | Fortify | guest / auth | login (5/min per account + 20/min per IP), register, password email/reset, 2FA, password confirm, password change | lockout after failures shows Turnstile |
| Account (`/account`) | photographers | `photographer.area`, `terms.accepted`; ownership checked in each controller (others' orders, entries, invoices, payouts → 404) | cart, checkout, entries, appeals, privacy requests, payout details, avatar upload | payout bank details encrypted at rest (Phase 18) |
| Upload API | verified users | uploads are owned by their user (`UploadController::ensureOwner`, others → 404); entry uploads need an open submission period | `uploads` 30/min, `upload-parts` 1200/min per user | bytes go browser → R2; PHP only signs URLs |
| Gateways, webhooks | gateways, mail providers | signatures / shared secrets / server-side verification | yes | fake gateway only outside production |
| Judge (`/judge`) | judges with 2FA | `JudgeAccess`: open rounds of the judge's own editions, own assignments; blind payloads (`JudgeEntryResource`) | `judge-api` 600/min | blind contract tested since Phase 16 |
| Sponsor (`/sponsor`) | sponsor viewers | own sponsor only | PDF 20/min | |
| Admin (`/admin`) | staff with 2FA | `can:` permission on every route except own profile, own exports and the dashboard (widgets check permissions) | on mail tests, exports, refunds, verification, kill switches … | |
| Horizon | super-admins | `viewHorizon` gate | — | |
| `/health` | anyone | details need `HEALTH_TOKEN` | result cached 10 s | no session or cookies |

### Fixed in this review

| Finding | Fix |
|---|---|
| Every plain `throttle:N,M` shared one counter per user/IP across all routes (Laravel's default key). The load test got 429s at checkout after saving entries; the impression beacon on every page view counted against the gateway return URL | `App\Http\Middleware\ThrottleRequests` (alias `throttle`): one counter per route; named limiters unchanged |
| Gateway return URL (`payments/{gateway}/return/…`) unthrottled; each valid call makes an outbound verification request | `throttle:60,1` |
| `POST /reset-password`, `POST /user/confirm-password`, `PUT /user/password` unthrottled (password/token guessing) | `throttle:6,1` |
| `POST /locale`, fake gateway decision, avatar upload unthrottled | `throttle:30,1` / `60,1` / `20,1` |
| Duplicate detection stored every match: one widely copied picture produced flags quadratic in its copies | closest 25 matches only (`uploads.processing.duplicate_max_matches`) |
| Four inline `onchange` handlers (would be blocked by the CSP) | `data-autosubmit` |

### Accepted

- `PUT storage/{path}` (Laravel's local-disk temporary upload URL) has no route middleware; the
  controller rejects requests without a valid signature. Only used with the `local` disk in development.
- `_inertia/devtools/*` exist but answer 403 outside `APP_ENV=local` (no gate configured).
- Account pages do not require a verified email (uploads and checkout do); kept from Phase 7.
- Admin search uses `LIKE '%…%'` on users (full scan); fine at the expected tens of thousands of users.

## 4. Performance review (indexes)

Every heavy page was rendered against the demo data with the query log on and each `SELECT`
run through `EXPLAIN` (script kept with the Phase 20 notes). Pages need 3–35 queries; none is N+1.
Missing indexes on tables that grow with traffic were added in
`2026_10_28_100000_add_performance_indexes`:

| Table | Index | Query |
|---|---|---|
| `orders` | `paid_at`; `(edition_id, status, paid_at)` | finance reports by payment date; dashboard revenue and latest orders |
| `refunds` | `(status, processed_at)` | finance reports |
| `entries` | `(edition_id, status)` | admin entries table and dashboard counts |
| `users` | `created_at` | dashboard sign-ups |
| `activity_log` | `created_at`, `event` | dashboard recent activity, activity filters |
| `email_logs` | `template_key` | email log filter |

Scheduled jobs (reconciliation, order expiry, upload cleanup, privacy) already had matching
`(status, created_at|expires_at)` indexes.

Other speed-ups: spatie/laravel-settings cache in Redis (`SETTINGS_CACHE_ENABLED=true` in
production; one query fewer per settings group per request), the site banner cached in Redis,
UI translations and locales sent as Inertia *once* props (not repeated on every navigation),
`php artisan optimize` + OPcache with `validate_timestamps=0` on deploy.

## 5. Full route list

Generated from `php artisan route:list --json -v` (428 routes). *Login / area* lists
authentication and area middleware; ownership checks inside controllers are not visible here
(see the summary above).

### Public site (49)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `/` | — | — | — |  |
| GET | `a/{code}` | — | — | — |  |
| GET | `archive` | — | — | — |  |
| GET | `blog` | — | — | — |  |
| GET | `blog/{slug}` | — | — | — |  |
| GET | `categories` | — | — | — |  |
| GET | `categories/{slug}` | — | — | — |  |
| GET | `contact` | — | — | — |  |
| POST | `contact` | — | — | contact | turnstile |
| POST | `cookie-consent` | — | — | 30,1 |  |
| GET | `email/unsubscribe/{category}` | signed | — | — |  |
| POST | `email/unsubscribe/{category}` | signed | — | 30,1 |  |
| GET | `faq` | — | — | — |  |
| GET | `fees-and-deadlines` | — | — | — |  |
| GET | `guardian-consent/{token}` | — | — | 30,1 |  |
| POST | `guardian-consent/{token}` | — | — | 10,1 |  |
| POST | `impersonation/stop` | auth | — | — |  |
| GET | `jury` | — | — | — |  |
| POST | `locale` | — | — | 30,1 |  |
| POST | `newsletter` | — | — | subscribe | turnstile |
| GET | `newsletter/confirm/{token}` | — | — | 20,1 |  |
| GET | `newsletter/unsubscribe/{subscriber}` | signed | — | — |  |
| POST | `newsletter/unsubscribe/{subscriber}` | signed | — | — |  |
| POST | `notify` | — | — | subscribe | turnstile |
| GET | `notify/confirm/{token}` | — | — | 20,1 |  |
| GET | `og/winners/{year}/{code}.jpg` | — | — | 120,1 |  |
| GET | `press` | — | — | — |  |
| GET | `press/access/{pressRequest}` | signed | — | 20,1 |  |
| GET | `press/download/{pressRequest}/{type}/{id}` | signed | — | 60,1 |  |
| POST | `press/leave` | — | — | 20,1 |  |
| POST | `press/requests` | — | — | 5,1 | turnstile |
| GET | `prizes` | — | — | — |  |
| GET | `r/{code}` | — | — | 30,1 |  |
| GET | `robots.txt` | — | — | — |  |
| GET | `sponsors` | — | — | — |  |
| GET | `verify/{code}` | — | — | 30,1 |  |
| GET | `vote` | — | — | — |  |
| GET | `vote/confirm/{token}` | — | — | 30,1 |  |
| POST | `vote/confirm/{token}` | — | — | 20,1 |  |
| GET | `vote/{round}` | — | — | — |  |
| GET | `vote/{round}/{code}` | — | — | — |  |
| POST | `vote/{round}/{code}` | — | — | votes | turnstile |
| GET | `winners` | — | — | — |  |
| GET | `winners/{year}` | — | — | — |  |
| GET | `winners/{year}/entry/{code}` | — | — | — |  |
| GET | `winners/{year}/{category}` | — | — | — |  |
| GET | `{fallbackPlaceholder}` | — | — | — |  |
| GET | `{type}` | — | — | — |  |
| GET | `{type}/versions/{version}` | — | — | — |  |

### Authentication (Fortify) (29)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `auth/google/callback` | guest | — | 10,1 |  |
| GET | `auth/google/redirect` | guest | — | 10,1 |  |
| POST | `email/verification-notification` | auth:web | — | 6,1 |  |
| GET | `email/verify` | auth:web | — | — |  |
| GET | `email/verify/{id}/{hash}` | auth:web, signed | — | 6,1 |  |
| GET | `forgot-password` | guest:web | — | — |  |
| POST | `forgot-password` | guest:web | — | password-email | turnstile |
| GET | `login` | guest:web | — | — |  |
| POST | `login` | guest:web | — | login | turnstile:after-failures |
| POST | `logout` | auth:web | — | — |  |
| GET | `register` | guest:web | — | — |  |
| POST | `register` | guest:web | — | register | turnstile |
| POST | `reset-password` | guest:web | — | 6,1 |  |
| GET | `reset-password/{token}` | guest:web | — | — |  |
| GET | `two-factor-challenge` | guest:web | — | — |  |
| POST | `two-factor-challenge` | guest:web | — | two-factor |  |
| GET | `user/confirm-password` | auth:web | — | — |  |
| POST | `user/confirm-password` | auth:web | — | 6,1 |  |
| GET | `user/confirmed-password-status` | auth:web | — | — |  |
| POST | `user/confirmed-two-factor-authentication` | auth:web, password.confirm | — | — |  |
| PUT | `user/password` | auth:web | — | 6,1 |  |
| PUT | `user/profile-information` | auth:web | — | — |  |
| DELETE | `user/two-factor-authentication` | auth:web, password.confirm | — | — |  |
| POST | `user/two-factor-authentication` | auth:web, password.confirm | — | — |  |
| GET | `user/two-factor-qr-code` | auth:web, password.confirm | — | — |  |
| GET | `user/two-factor-recovery-codes` | auth:web, password.confirm | — | — |  |
| POST | `user/two-factor-recovery-codes` | auth:web, password.confirm | — | — |  |
| GET | `user/two-factor-secret-key` | auth:web, password.confirm | — | — |  |
| GET | `user/two-factor-setup` | auth, password.confirm | — | — |  |

### Account (42)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `account` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/ambassador` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/cart` | auth, photographer.area, terms.accepted | — | — |  |
| DELETE | `account/cart/coupon` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/cart/coupon` | auth, photographer.area, terms.accepted | — | 10,1 |  |
| PUT | `account/cart/currency` | auth, photographer.area, terms.accepted | — | — |  |
| DELETE | `account/cart/{entry}` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/cart/{entry}` | auth, photographer.area, terms.accepted | — | 60,1 |  |
| GET | `account/certificates` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/certificates/{certificate}/download` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/checkout` | auth, photographer.area, terms.accepted | — | 10,1 |  |
| GET | `account/entries` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/entries` | auth, photographer.area, terms.accepted | — | 30,1 |  |
| GET | `account/entries/new` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/entries/uploads/{category}` | auth, photographer.area, terms.accepted | — | — |  |
| DELETE | `account/entries/{entry}` | auth, photographer.area, terms.accepted | — | — |  |
| PUT | `account/entries/{entry}` | auth, photographer.area, terms.accepted | — | 60,1 |  |
| POST | `account/entries/{entry}/appeal` | auth, photographer.area, terms.accepted | — | 5,1 |  |
| GET | `account/entries/{entry}/edit` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/guardian-consent` | auth, photographer.area, terms.accepted | — | 6,1 |  |
| GET | `account/invoices/{invoice}` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/orders/{order}` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/orders/{order}/cancel` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/payments` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/payouts/{payout}` | auth, photographer.area, terms.accepted | — | — |  |
| PUT | `account/payouts/{payout}` | auth, photographer.area, terms.accepted | — | 10,1 |  |
| DELETE | `account/privacy/deletion` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/privacy/deletion` | auth, photographer.area, terms.accepted | — | 6,1 |  |
| POST | `account/privacy/exports` | auth, photographer.area, terms.accepted | — | 6,1 |  |
| GET | `account/privacy/exports/{privacyRequest}` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/profile` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/profile` | auth, photographer.area, terms.accepted | — | 20,1 |  |
| GET | `account/referrals` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/results` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/settings` | auth, photographer.area, terms.accepted | — | — |  |
| PUT | `account/settings/notifications` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/share-cards` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/share-cards/{card}/download` | auth, photographer.area, terms.accepted | — | — |  |
| GET | `account/terms` | auth | — | — |  |
| POST | `account/terms` | auth | — | — |  |
| GET | `account/verification/{verification}` | auth, photographer.area, terms.accepted | — | — |  |
| POST | `account/verification/{verification}` | auth, photographer.area, terms.accepted | — | 10,1 |  |

### Upload API (10)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| POST | `uploads` | auth, verified, submissions.open | — | uploads |  |
| POST | `uploads/verification` | auth, verified | — | uploads |  |
| POST | `uploads/verification/{upload}/complete` | auth, verified | — | uploads |  |
| GET | `uploads/verification/{upload}/parts` | auth, verified | — | upload-parts |  |
| POST | `uploads/verification/{upload}/parts` | auth, verified | — | upload-parts |  |
| DELETE | `uploads/{upload}` | auth, verified | — | uploads |  |
| GET | `uploads/{upload}` | auth, verified | — | upload-parts |  |
| POST | `uploads/{upload}/complete` | auth, verified, submissions.open | — | uploads |  |
| GET | `uploads/{upload}/parts` | auth, verified, submissions.open | — | upload-parts |  |
| POST | `uploads/{upload}/parts` | auth, verified, submissions.open | — | upload-parts |  |

### Gateways, webhooks, tracking (9)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| POST | `go/i` | — | — | 120,1 |  |
| GET | `go/s/{sponsor}/{placement}` | — | — | 60,1 |  |
| GET | `payments/fake/{transaction}` | — | — | — |  |
| POST | `payments/fake/{transaction}` | — | — | 60,1 |  |
| GET | `payments/redirect` | auth | — | — |  |
| GET, POST | `payments/{gateway}/return/{outcome}` | — | — | 60,1 |  |
| POST | `payments/{gateway}/webhook` | — | — | 120,1 |  |
| POST | `webhooks/mail/mailgun` | — | — | 300,1 |  |
| POST | `webhooks/mail/postmark` | — | — | 300,1 |  |

### Judge (9)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `judge` | auth, verified, judge.area, two-factor.required | — | — |  |
| GET | `judge/rounds/{round}` | auth, verified, judge.area, two-factor.required | — | judge-api |  |
| GET | `judge/rounds/{round}/chair` | auth, verified, judge.area, two-factor.required | — | judge-api |  |
| POST | `judge/rounds/{round}/conflicts/{assignment}` | auth, verified, judge.area, two-factor.required | — | judge-api, 10,1 |  |
| GET | `judge/rounds/{round}/entries` | auth, verified, judge.area, two-factor.required | — | judge-api |  |
| PUT | `judge/rounds/{round}/ranking` | auth, verified, judge.area, two-factor.required | — | judge-api |  |
| PUT | `judge/rounds/{round}/scores` | auth, verified, judge.area, two-factor.required | — | judge-api |  |
| PUT | `judge/rounds/{round}/scores/{assignment}` | auth, verified, judge.area, two-factor.required | — | judge-api |  |
| GET | `judge/rounds/{round}/summary` | auth, verified, judge.area, two-factor.required | — | judge-api |  |

### Sponsor (2)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `sponsor` | auth, verified, sponsor.area | — | — |  |
| GET | `sponsor/report.pdf` | auth, verified, sponsor.area | — | 20,1 |  |

### Admin (250)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `admin` | auth, verified, admin.area, two-factor.required | — | — |  |
| GET | `admin/activity` | auth, verified, admin.area, two-factor.required | activity.view | — |  |
| GET | `admin/ambassadors` | auth, verified, admin.area, two-factor.required | marketing.view | — |  |
| POST | `admin/ambassadors` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/ambassadors/create` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| DELETE | `admin/ambassadors/{ambassador}` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| PUT | `admin/ambassadors/{ambassador}` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/ambassadors/{ambassador}/edit` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/analytics` | auth, verified, admin.area, two-factor.required | reports.view | — |  |
| POST | `admin/analytics/{edition}/refresh` | auth, verified, admin.area, two-factor.required | reports.view | 3,1 |  |
| GET | `admin/analytics/{edition}/{section}.csv` | auth, verified, admin.area, two-factor.required | reports.export | 30,1 |  |
| GET | `admin/appeals` | auth, verified, admin.area, two-factor.required | entries.view | — |  |
| POST | `admin/appeals/{appeal}/decision` | auth, verified, admin.area, two-factor.required | entries.view, entries.moderate | — |  |
| GET | `admin/campaigns` | auth, verified, admin.area, two-factor.required | marketing.view | — |  |
| POST | `admin/campaigns` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/campaigns/create` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| DELETE | `admin/campaigns/{campaign}` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/campaigns/{campaign}` | auth, verified, admin.area, two-factor.required | marketing.view | — |  |
| PUT | `admin/campaigns/{campaign}` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| POST | `admin/campaigns/{campaign}/cancel` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/campaigns/{campaign}/edit` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| POST | `admin/campaigns/{campaign}/schedule` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | 10,1 |  |
| POST | `admin/campaigns/{campaign}/test` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | 10,1 |  |
| GET | `admin/contact-messages` | auth, verified, admin.area, two-factor.required | cms.view | — |  |
| GET | `admin/contact-messages/{contactMessage}` | auth, verified, admin.area, two-factor.required | cms.view | — |  |
| POST | `admin/contact-messages/{contactMessage}/handled` | auth, verified, admin.area, two-factor.required | cms.view, cms.update | — |  |
| GET | `admin/duplicates` | auth, verified, admin.area, two-factor.required | entries.view | — |  |
| POST | `admin/duplicates/{duplicate}/dismiss` | auth, verified, admin.area, two-factor.required | entries.view, entries.moderate | — |  |
| GET | `admin/editions` | auth, verified, admin.area, two-factor.required | editions.view | — |  |
| POST | `admin/editions` | auth, verified, admin.area, two-factor.required | editions.create | — |  |
| GET | `admin/editions/create` | auth, verified, admin.area, two-factor.required | editions.view, editions.create | — |  |
| DELETE | `admin/editions/{edition}` | auth, verified, admin.area, two-factor.required | editions.delete | — |  |
| GET | `admin/editions/{edition}` | auth, verified, admin.area, two-factor.required | editions.view | — |  |
| PUT | `admin/editions/{edition}` | auth, verified, admin.area, two-factor.required | editions.update | — |  |
| POST | `admin/editions/{edition}/activate` | auth, verified, admin.area, two-factor.required | editions.activate | — |  |
| GET | `admin/editions/{edition}/categories` | auth, verified, admin.area, two-factor.required | categories.view | — |  |
| POST | `admin/editions/{edition}/categories` | auth, verified, admin.area, two-factor.required | categories.create | — |  |
| GET | `admin/editions/{edition}/categories/create` | auth, verified, admin.area, two-factor.required | categories.create | — |  |
| POST | `admin/editions/{edition}/categories/reorder` | auth, verified, admin.area, two-factor.required | categories.update | — |  |
| DELETE | `admin/editions/{edition}/categories/{category}` | auth, verified, admin.area, two-factor.required | categories.delete | — |  |
| PUT | `admin/editions/{edition}/categories/{category}` | auth, verified, admin.area, two-factor.required | categories.update | — |  |
| GET | `admin/editions/{edition}/categories/{category}/edit` | auth, verified, admin.area, two-factor.required | categories.update | — |  |
| POST | `admin/editions/{edition}/clone` | auth, verified, admin.area, two-factor.required | editions.create | — |  |
| GET | `admin/editions/{edition}/conflicts` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| POST | `admin/editions/{edition}/conflicts` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| DELETE | `admin/editions/{edition}/conflicts/{conflict}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/coupons` | auth, verified, admin.area, two-factor.required | coupons.view | — |  |
| POST | `admin/editions/{edition}/coupons` | auth, verified, admin.area, two-factor.required | coupons.create | — |  |
| GET | `admin/editions/{edition}/coupons/bulk` | auth, verified, admin.area, two-factor.required | coupons.create | — |  |
| POST | `admin/editions/{edition}/coupons/bulk` | auth, verified, admin.area, two-factor.required | coupons.create | — |  |
| GET | `admin/editions/{edition}/coupons/create` | auth, verified, admin.area, two-factor.required | coupons.create | — |  |
| GET | `admin/editions/{edition}/coupons/export` | auth, verified, admin.area, two-factor.required | coupons.view | — |  |
| DELETE | `admin/editions/{edition}/coupons/{coupon}` | auth, verified, admin.area, two-factor.required | coupons.delete | — |  |
| GET | `admin/editions/{edition}/coupons/{coupon}` | auth, verified, admin.area, two-factor.required | coupons.view | — |  |
| PUT | `admin/editions/{edition}/coupons/{coupon}` | auth, verified, admin.area, two-factor.required | coupons.update | — |  |
| GET | `admin/editions/{edition}/coupons/{coupon}/edit` | auth, verified, admin.area, two-factor.required | coupons.update | — |  |
| GET | `admin/editions/{edition}/edit` | auth, verified, admin.area, two-factor.required | editions.update | — |  |
| GET | `admin/editions/{edition}/fees` | auth, verified, admin.area, two-factor.required | editions.view | — |  |
| PUT | `admin/editions/{edition}/fees` | auth, verified, admin.area, two-factor.required | editions.update | — |  |
| DELETE | `admin/editions/{edition}/force-phase` | auth, verified, admin.area, two-factor.required | editions.force-phase | — |  |
| POST | `admin/editions/{edition}/force-phase` | auth, verified, admin.area, two-factor.required | editions.force-phase | — |  |
| GET | `admin/editions/{edition}/judges` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| POST | `admin/editions/{edition}/judges` | auth, verified, admin.area, two-factor.required | judging.manage | 30,1 |  |
| DELETE | `admin/editions/{edition}/judges/{judge}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| PUT | `admin/editions/{edition}/judges/{judge}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/jury` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| POST | `admin/editions/{edition}/jury` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/jury/create` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| POST | `admin/editions/{edition}/jury/reorder` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| DELETE | `admin/editions/{edition}/jury/{juryMember}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| PUT | `admin/editions/{edition}/jury/{juryMember}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/jury/{juryMember}/edit` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/prizes` | auth, verified, admin.area, two-factor.required | categories.view | — |  |
| POST | `admin/editions/{edition}/prizes` | auth, verified, admin.area, two-factor.required | categories.create | — |  |
| GET | `admin/editions/{edition}/prizes/create` | auth, verified, admin.area, two-factor.required | categories.create | — |  |
| DELETE | `admin/editions/{edition}/prizes/{prize}` | auth, verified, admin.area, two-factor.required | categories.delete | — |  |
| PUT | `admin/editions/{edition}/prizes/{prize}` | auth, verified, admin.area, two-factor.required | categories.update | — |  |
| GET | `admin/editions/{edition}/prizes/{prize}/edit` | auth, verified, admin.area, two-factor.required | categories.update | — |  |
| GET | `admin/editions/{edition}/results` | auth, verified, admin.area, two-factor.required | results.view | — |  |
| GET | `admin/editions/{edition}/results/awards` | auth, verified, admin.area, two-factor.required | results.view | — |  |
| POST | `admin/editions/{edition}/results/awards` | auth, verified, admin.area, two-factor.required | results.manage | — |  |
| DELETE | `admin/editions/{edition}/results/awards/{award}` | auth, verified, admin.area, two-factor.required | results.manage | — |  |
| GET | `admin/editions/{edition}/results/certificates` | auth, verified, admin.area, two-factor.required | results.view | — |  |
| POST | `admin/editions/{edition}/results/certificates/generate` | auth, verified, admin.area, two-factor.required | results.manage | 6,1 |  |
| GET | `admin/editions/{edition}/results/certificates/templates/{type}` | auth, verified, admin.area, two-factor.required | results.view | — |  |
| PUT | `admin/editions/{edition}/results/certificates/templates/{type}` | auth, verified, admin.area, two-factor.required | results.manage | — |  |
| GET | `admin/editions/{edition}/results/certificates/templates/{type}/preview` | auth, verified, admin.area, two-factor.required | results.view | 30,1 |  |
| GET | `admin/editions/{edition}/results/certificates/{certificate}/download` | auth, verified, admin.area, two-factor.required | results.view | — |  |
| POST | `admin/editions/{edition}/results/compute` | auth, verified, admin.area, two-factor.required | results.manage | — |  |
| GET | `admin/editions/{edition}/results/entries` | auth, verified, admin.area, two-factor.required | results.view | — |  |
| POST | `admin/editions/{edition}/results/entries/{entryResult}/override` | auth, verified, admin.area, two-factor.required | results.manage | — |  |
| POST | `admin/editions/{edition}/results/publish` | auth, verified, admin.area, two-factor.required | results.publish | 6,1 |  |
| PUT | `admin/editions/{edition}/results/schedule` | auth, verified, admin.area, two-factor.required | results.publish | — |  |
| GET | `admin/editions/{edition}/rounds` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| POST | `admin/editions/{edition}/rounds` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/rounds/create` | auth, verified, admin.area, two-factor.required | judging.view, judging.manage | — |  |
| DELETE | `admin/editions/{edition}/rounds/{round}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/rounds/{round}` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| PUT | `admin/editions/{edition}/rounds/{round}` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| POST | `admin/editions/{edition}/rounds/{round}/advance` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| POST | `admin/editions/{edition}/rounds/{round}/assignments` | auth, verified, admin.area, two-factor.required | judging.manage | 20,1 |  |
| GET | `admin/editions/{edition}/rounds/{round}/edit` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| GET | `admin/editions/{edition}/rounds/{round}/results` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| GET | `admin/editions/{edition}/rounds/{round}/results.csv` | auth, verified, admin.area, two-factor.required | judging.view | — |  |
| POST | `admin/editions/{edition}/rounds/{round}/results/{entry}/decision` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| POST | `admin/editions/{edition}/rounds/{round}/status` | auth, verified, admin.area, two-factor.required | judging.manage | — |  |
| POST | `admin/editions/{edition}/sponsor-tiers` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| DELETE | `admin/editions/{edition}/sponsor-tiers/{sponsorTier}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| PUT | `admin/editions/{edition}/sponsor-tiers/{sponsorTier}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| GET | `admin/editions/{edition}/sponsors` | auth, verified, admin.area, two-factor.required | sponsors.view | — |  |
| POST | `admin/editions/{edition}/sponsors` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| DELETE | `admin/editions/{edition}/sponsors/{sponsorAssignment}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| PUT | `admin/editions/{edition}/sponsors/{sponsorAssignment}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| GET | `admin/editions/{edition}/timeline` | auth, verified, admin.area, two-factor.required | editions.update | — |  |
| PUT | `admin/editions/{edition}/timeline` | auth, verified, admin.area, two-factor.required | editions.update | — |  |
| GET | `admin/editions/{edition}/voting` | auth, verified, admin.area, two-factor.required | voting.view | — |  |
| POST | `admin/editions/{edition}/voting` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| GET | `admin/editions/{edition}/voting/create` | auth, verified, admin.area, two-factor.required | voting.view, voting.manage | — |  |
| DELETE | `admin/editions/{edition}/voting/{votingRound}` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| GET | `admin/editions/{edition}/voting/{votingRound}` | auth, verified, admin.area, two-factor.required | voting.view | — |  |
| PUT | `admin/editions/{edition}/voting/{votingRound}` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/award` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/close` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| GET | `admin/editions/{edition}/voting/{votingRound}/edit` | auth, verified, admin.area, two-factor.required | voting.view, voting.manage | — |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/open` | auth, verified, admin.area, two-factor.required | voting.manage | 10,1 |  |
| PUT | `admin/editions/{edition}/voting/{votingRound}/pool` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| GET | `admin/editions/{edition}/voting/{votingRound}/ranking` | auth, verified, admin.area, two-factor.required | voting.view | — |  |
| GET | `admin/editions/{edition}/voting/{votingRound}/review` | auth, verified, admin.area, two-factor.required | voting.view | — |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/scan` | auth, verified, admin.area, two-factor.required | voting.manage | 10,1 |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/votes/keep` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/votes/restore` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| POST | `admin/editions/{edition}/voting/{votingRound}/votes/void` | auth, verified, admin.area, two-factor.required | voting.manage | — |  |
| POST | `admin/editor-images` | auth, verified, admin.area, two-factor.required | cms.create | 30,1 |  |
| GET | `admin/emails/log` | auth, verified, admin.area, two-factor.required | emails.view | — |  |
| GET | `admin/emails/suppressions` | auth, verified, admin.area, two-factor.required | emails.view | — |  |
| POST | `admin/emails/suppressions` | auth, verified, admin.area, two-factor.required | emails.update | — |  |
| DELETE | `admin/emails/suppressions/{suppression}` | auth, verified, admin.area, two-factor.required | emails.update | — |  |
| GET | `admin/emails/templates` | auth, verified, admin.area, two-factor.required | emails.view | — |  |
| GET | `admin/emails/templates/{template}` | auth, verified, admin.area, two-factor.required | emails.view | — |  |
| PUT | `admin/emails/templates/{template}` | auth, verified, admin.area, two-factor.required | emails.update | — |  |
| POST | `admin/emails/templates/{template}/preview` | auth, verified, admin.area, two-factor.required | emails.view | 120,1 |  |
| POST | `admin/emails/templates/{template}/reset` | auth, verified, admin.area, two-factor.required | emails.update | — |  |
| POST | `admin/emails/templates/{template}/test` | auth, verified, admin.area, two-factor.required | emails.update | 10,1 |  |
| GET | `admin/entries` | auth, verified, admin.area, two-factor.required | entries.view | — |  |
| POST | `admin/entries/bulk` | auth, verified, admin.area, two-factor.required | entries.view | 30,1 |  |
| POST | `admin/entries/export` | auth, verified, admin.area, two-factor.required | entries.view, entries.export | 10,1 |  |
| GET | `admin/entries/{entry}` | auth, verified, admin.area, two-factor.required | entries.view | — |  |
| POST | `admin/entries/{entry}/moderate` | auth, verified, admin.area, two-factor.required | entries.view | 60,1 |  |
| GET | `admin/exports` | auth, verified, admin.area, two-factor.required | — | — |  |
| GET | `admin/exports/{export}/download` | auth, verified, admin.area, two-factor.required | — | — |  |
| GET | `admin/faqs` | auth, verified, admin.area, two-factor.required | cms.view | — |  |
| POST | `admin/faqs` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| GET | `admin/faqs/create` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| POST | `admin/faqs/reorder` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| DELETE | `admin/faqs/{faq}` | auth, verified, admin.area, two-factor.required | cms.delete | — |  |
| PUT | `admin/faqs/{faq}` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/faqs/{faq}/edit` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/invoices/{invoice}` | auth, verified, admin.area, two-factor.required | orders.view | — |  |
| GET | `admin/operations` | auth, verified, admin.area, two-factor.required | operations.view | — |  |
| PUT | `admin/operations/banner` | auth, verified, admin.area, two-factor.required | operations.view, operations.banner | 20,1 |  |
| PUT | `admin/operations/payments` | auth, verified, admin.area, two-factor.required | operations.view, operations.payments | 20,1 |  |
| GET | `admin/orders` | auth, verified, admin.area, two-factor.required | orders.view | — |  |
| GET | `admin/orders/{order}` | auth, verified, admin.area, two-factor.required | orders.view | — |  |
| POST | `admin/orders/{order}/refunds` | auth, verified, admin.area, two-factor.required | refunds.issue | 20,1 |  |
| POST | `admin/orders/{order}/verify` | auth, verified, admin.area, two-factor.required | orders.verify | 20,1 |  |
| GET | `admin/pages` | auth, verified, admin.area, two-factor.required | cms.view | — |  |
| POST | `admin/pages` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| GET | `admin/pages/create` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| DELETE | `admin/pages/{page}` | auth, verified, admin.area, two-factor.required | cms.delete | — |  |
| PUT | `admin/pages/{page}` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/pages/{page}/edit` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/payouts` | auth, verified, admin.area, two-factor.required | payouts.view | — |  |
| GET | `admin/payouts/{payout}` | auth, verified, admin.area, two-factor.required | payouts.manage | — |  |
| PUT | `admin/payouts/{payout}` | auth, verified, admin.area, two-factor.required | payouts.manage | — |  |
| GET | `admin/posts` | auth, verified, admin.area, two-factor.required | cms.view | — |  |
| POST | `admin/posts` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| GET | `admin/posts/create` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| DELETE | `admin/posts/{post}` | auth, verified, admin.area, two-factor.required | cms.delete | — |  |
| PUT | `admin/posts/{post}` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/posts/{post}/edit` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/press/assets` | auth, verified, admin.area, two-factor.required | press.view | — |  |
| POST | `admin/press/assets` | auth, verified, admin.area, two-factor.required | press.view, press.manage | 30,1 |  |
| GET | `admin/press/assets/create` | auth, verified, admin.area, two-factor.required | press.view, press.manage | — |  |
| DELETE | `admin/press/assets/{asset}` | auth, verified, admin.area, two-factor.required | press.view, press.manage | — |  |
| PUT | `admin/press/assets/{asset}` | auth, verified, admin.area, two-factor.required | press.view, press.manage | 30,1 |  |
| GET | `admin/press/assets/{asset}/edit` | auth, verified, admin.area, two-factor.required | press.view, press.manage | — |  |
| GET | `admin/press/requests` | auth, verified, admin.area, two-factor.required | press.view | — |  |
| POST | `admin/press/requests/{pressRequest}/decision` | auth, verified, admin.area, two-factor.required | press.view, press.manage | 60,1 |  |
| GET | `admin/privacy` | auth, verified, admin.area, two-factor.required | privacy.view | — |  |
| POST | `admin/privacy/{privacyRequest}/cancel` | auth, verified, admin.area, two-factor.required | privacy.manage | — |  |
| GET | `admin/profile` | auth, verified, admin.area, two-factor.required | — | — |  |
| GET | `admin/profile/recovery-codes` | auth, verified, admin.area, two-factor.required, password.confirm | — | — |  |
| GET | `admin/referrals` | auth, verified, admin.area, two-factor.required | marketing.view | — |  |
| PUT | `admin/referrals/settings` | auth, verified, admin.area, two-factor.required | marketing.view, marketing.manage | — |  |
| GET | `admin/reports` | auth, verified, admin.area, two-factor.required | reports.view | — |  |
| POST | `admin/reports/export` | auth, verified, admin.area, two-factor.required | reports.export | 10,1 |  |
| GET | `admin/settings/analytics` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/analytics` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/billing` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/billing` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/branding` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/branding` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/gallery` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/gallery` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/general` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/general` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/mail` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/mail` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| POST | `admin/settings/mail/test` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | 5,1 |  |
| GET | `admin/settings/moderation` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/moderation` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/privacy` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/privacy` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/seo` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/seo` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/settings/sitemap` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| POST | `admin/settings/sitemap` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | 6,1 |  |
| GET | `admin/settings/storage` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| POST | `admin/settings/storage/test` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | 10,1 |  |
| GET | `admin/settings/watermark` | auth, verified, admin.area, two-factor.required | settings.view | — |  |
| PUT | `admin/settings/watermark` | auth, verified, admin.area, two-factor.required | settings.view, settings.update | — |  |
| GET | `admin/sponsors` | auth, verified, admin.area, two-factor.required | sponsors.view | — |  |
| POST | `admin/sponsors` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.create | — |  |
| GET | `admin/sponsors/create` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.create | — |  |
| DELETE | `admin/sponsors/{sponsor}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.delete | — |  |
| PUT | `admin/sponsors/{sponsor}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| GET | `admin/sponsors/{sponsor}/edit` | auth, verified, admin.area, two-factor.required | sponsors.view | — |  |
| GET | `admin/sponsors/{sponsor}/report` | auth, verified, admin.area, two-factor.required | sponsors.view | — |  |
| GET | `admin/sponsors/{sponsor}/report/{edition}.pdf` | auth, verified, admin.area, two-factor.required | sponsors.view | 20,1 |  |
| POST | `admin/sponsors/{sponsor}/viewers` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | 20,1 |  |
| DELETE | `admin/sponsors/{sponsor}/viewers/{user}` | auth, verified, admin.area, two-factor.required | sponsors.view, sponsors.update | — |  |
| GET | `admin/terms` | auth, verified, admin.area, two-factor.required | cms.view | — |  |
| POST | `admin/terms` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| GET | `admin/terms/create` | auth, verified, admin.area, two-factor.required | cms.create | — |  |
| DELETE | `admin/terms/{term}` | auth, verified, admin.area, two-factor.required | cms.delete | — |  |
| PUT | `admin/terms/{term}` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/terms/{term}/edit` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| POST | `admin/terms/{term}/publish` | auth, verified, admin.area, two-factor.required | cms.update | — |  |
| GET | `admin/users` | auth, verified, admin.area, two-factor.required | users.view | — |  |
| GET | `admin/users/{user}` | auth, verified, admin.area, two-factor.required | users.view | — |  |
| DELETE | `admin/users/{user}/block` | auth, verified, admin.area, two-factor.required | users.view, users.block | — |  |
| POST | `admin/users/{user}/block` | auth, verified, admin.area, two-factor.required | users.view, users.block | — |  |
| POST | `admin/users/{user}/impersonate` | auth, verified, admin.area, two-factor.required | users.view, users.impersonate | — |  |
| PUT | `admin/users/{user}/roles` | auth, verified, admin.area, two-factor.required | users.view, users.assign-roles | — |  |
| POST | `admin/users/{user}/verification` | auth, verified, admin.area, two-factor.required | users.view, users.update | 6,1 |  |
| GET | `admin/verification` | auth, verified, admin.area, two-factor.required | entries.view | — |  |
| POST | `admin/verification` | auth, verified, admin.area, two-factor.required | entries.view, entries.moderate | — |  |
| GET | `admin/verification/{verification}` | auth, verified, admin.area, two-factor.required | entries.view | — |  |
| POST | `admin/verification/{verification}/decision` | auth, verified, admin.area, two-factor.required | entries.view, entries.moderate | — |  |
| GET | `admin/verification/{verification}/files/{upload}` | auth, verified, admin.area, two-factor.required | entries.view | — |  |

### Horizon (22)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `horizon/api/batches` | — | — | — | Authenticate |
| POST | `horizon/api/batches/retry/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/batches/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/jobs/completed` | — | — | — | Authenticate |
| GET | `horizon/api/jobs/failed` | — | — | — | Authenticate |
| GET | `horizon/api/jobs/failed/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/jobs/pending` | — | — | — | Authenticate |
| POST | `horizon/api/jobs/retry/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/jobs/silenced` | — | — | — | Authenticate |
| GET | `horizon/api/jobs/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/masters` | — | — | — | Authenticate |
| GET | `horizon/api/metrics/jobs` | — | — | — | Authenticate |
| GET | `horizon/api/metrics/jobs/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/metrics/queues` | — | — | — | Authenticate |
| GET | `horizon/api/metrics/queues/{id}` | — | — | — | Authenticate |
| GET | `horizon/api/monitoring` | — | — | — | Authenticate |
| POST | `horizon/api/monitoring` | — | — | — | Authenticate |
| DELETE | `horizon/api/monitoring/{tag}` | — | — | — | Authenticate |
| GET | `horizon/api/monitoring/{tag}` | — | — | — | Authenticate |
| GET | `horizon/api/stats` | — | — | — | Authenticate |
| GET | `horizon/api/workload` | — | — | — | Authenticate |
| GET | `horizon/{view?}` | — | — | — | Authenticate |

### Framework / infrastructure (6)

| Method | URI | Login / area | Permission | Rate limit | Other |
|---|---|---|---|---|---|
| GET | `_inertia/devtools/entries` | — | — | — | PreventPreviousUrlTracking, PreserveFlashData, Authorize |
| GET | `_inertia/devtools/entries/{id}` | — | — | — | PreventPreviousUrlTracking, PreserveFlashData, Authorize |
| GET | `health` | — | — | — |  |
| GET | `storage/{path}` | — | — | — |  |
| PUT | `storage/{path}` | — | — | — |  |
| GET | `up` | — | — | — |  |
