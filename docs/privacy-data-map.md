# Privacy data map

What personal data the platform stores, what an account deletion does to it, and what retention
removes. The organiser's privacy policy must match this document. The code is in
`App\Actions\Privacy\EraseUser` and `App\Console\Commands\ApplyRetention`.

## Account deletion

1. The user asks from Settings → *Your data*, confirming with their password.
2. After **14 days** (`PrivacyRequest::GRACE_DAYS`) the hourly `privacy:process` carries it out.
   The user can cancel until then (Settings, or support in Admin → Privacy requests).
3. A final email goes to the old address, then the path below is chosen:

- **Never paid** (no order ever took money): **everything is deleted**, including every
  uploaded file (originals and derivatives).
- **Paid at least once**: the account is **anonymised**. Personal data is removed. Financial
  records and the entries needed for results are kept, attached to an anonymous user.

| Data | Never paid | Paid (anonymised) |
|---|---|---|
| Name, email, password, 2FA secrets | deleted | replaced: "Deleted user", `deleted-{id}@deleted.invalid`, random password, 2FA cleared; account blocked, `anonymized_at` set |
| Country (`users.country`) | deleted | **kept**: revenue reports by country |
| Roles | deleted | removed |
| Profile (display name, city, bio, links, date of birth, phone) and avatar file | deleted | deleted |
| Google sign-in links | deleted | deleted |
| Draft / in-cart entries (never submitted) and their files | deleted | deleted |
| Submitted entries (incl. rejected, withdrawn, disqualified) and their image files | deleted | **kept**: needed for judging and published results; shown without the entrant's name |
| Uploads not used by a kept entry | deleted | deleted |
| Orders, payments, refunds that took money | — | **kept**: accounting and tax obligations |
| Unpaid orders (pending, failed, cancelled, expired) | deleted | deleted |
| Invoices and credit notes (PDFs include the buyer's name and email as issued) | — | **kept**: legal requirement to keep issued invoices |
| Entry results and awards (stage, rank, jury citation) | deleted with the entries | **kept**: part of the published results |
| Certificates (code, entry title, award) and their PDFs | deleted | row **kept** so the code still verifies, but the name becomes "Name withheld"; PDF deleted |
| Prize payouts: payment details (encrypted) | deleted | details deleted; amount, status, reference and dates **kept** for accounting |
| Carts | deleted | deleted |
| Terms acceptances (version, date, IP) | deleted | **kept**: proof of the terms the kept entries were submitted under |
| Guardian consent (guardian name, email, IP) | deleted | **kept**: proof of consent for a minor's kept entries |
| Cookie consent records | deleted | kept without the user link |
| Email log, suppression, reminder records | deleted | deleted |
| Newsletter and notify-me sign-ups (by email) | deleted | deleted |
| Contact form messages (by user or email) | deleted | deleted |
| Data export ZIPs | deleted | deleted |
| Activity log | links to the deleted user id; removed by log retention | same |
| Privacy request row | kept (no user link): proof the deletion was done | kept |

## Public display (winners gallery and press, Phase 21)

Once an edition's results are published, entries that won an award or reached the final appear
in the public gallery (`/winners`) and award images in the press area.

- **What is shown**: the photographs, titles, captions, locations, the statement and the jury
  citation — and, only when *Profile → Public display* is ticked (default on, explained on the
  profile page), the display name (or name), country and the first 280 characters of the bio.
  Email, phone, date of birth, city, links and the avatar are never shown.
- **Turning it off** hides the name everywhere at once (the gallery cache is cleared): pages, share
  images and press credits ("Courtesy of …"). Share images already copied by social networks
  cannot be recalled.
- **Deleted accounts** (anonymised) are always shown without a name.
- Disqualified or withdrawn entries leave the gallery.

**Press requests**: a journalist's name, outlet, email, website, message and IP address are stored
to review the request. They are deleted 24 months after the request, once any access has expired
(`privacy:retention`). Downloads are logged (activity log `press`).

## People's Choice voting (Phase 22)

Anyone can vote with an email address; no account is needed.

- **Stored per vote**: the entry, the email *domain* (e.g. `gmail.com`) and salted, one-way hashes
  of the email address (normalised: lower case, without `+tags`, Gmail dots removed), the IP address,
  its /24 (IPv4) or /48 (IPv6) network and the browser user agent — HMAC-SHA256 with
  `VOTING_HASH_KEY`, scoped to the round so votes cannot be linked across rounds. The plain email
  address and IP address are **never stored**: the address only travels in the queued confirmation
  email. The confirmation token is stored as a SHA-256 hash.
- **Purpose**: one vote per address and category, and spotting manipulation (many voters behind one
  IP or network, bursts, scripts). Staff see only the domain and the first characters of each hash.
- **Retention** (`privacy:retention`): unconfirmed votes a week after their link expired; every vote
  of a round `voting.retention_months` (12) after it closed. The per-entry counts stay.
- **Photographers in the pool**: their photographs and titles are shown while the vote runs; their
  name only once the edition's results are published (or earlier if the round says so), and always
  subject to *Profile → Public display*. They get one email with their voting link
  (`voting.entry_in_pool`, category *Results*, so the results opt-out applies).

## Analytics and attribution (Phase 23)

- **Visitor counts**: each public page view adds the session to a per-day set of hashed keys in
  the cache (kept two days); only the number of unique visitors per day is stored
  (`daily_visitors`). No cookie of its own, nothing that identifies a visitor.
- **First visit of an account** (`user_attributions`): source, medium, campaign, term, content,
  referring site and landing page — only when the visitor accepted *analytics* cookies. It waits
  in the server-side session until then and is dropped if they decline. Deleted with the account;
  included in the data export (`profile.json → first_visit`).
- **Aggregates** (`daily_edition_stats`, `edition_stats`) hold counts and sums only.

## Data export

Settings → *Your data* → *Request my data* (one a day). A queued job builds a ZIP containing:

- `profile.json`, `entries.json`, `orders.json`, `consents.json` (terms, cookies, guardian,
  email lists) and `emails.json`;
- `images.json`: signed links to the original files, valid 7 days.

The user gets an email with a link that works when signed in. The file is deleted after 7 days
(`privacy:process`).

## Retention (Settings → Privacy, both off by default)

| Setting | Effect |
|---|---|
| Delete original files of non-selected entries after N months | Counted from the start of an edition's *results* phase. Originals of uploads not used by a submitted entry (rejected, withdrawn, disqualified, drafts, unused uploads) are deleted from storage. The upload row, thumbnail and preview stay. *Phase 18 narrows "selected" to awarded and shortlisted entries* (`ApplyRetention::selectedStatuses()`). |
| Delete logs after N days | Activity log, email log and cookie-consent records older than N days. |

Other automatic clean-ups: staff report exports after 7 days, abandoned upload sessions (Phase 8),
unpaid orders after their expiry (Phase 11).

## Cookies

| Category | Cookies | Needs consent |
|---|---|---|
| Necessary | session, XSRF-TOKEN, remember-me, `cookie_consent` | no |
| Analytics | Google Analytics 4 (`_ga*`), only if a measurement id is set; `first_touch` (encrypted first-visit source, 90 days, Phase 23) | yes (unless "require consent" is switched off in Settings → Analytics) |
| Marketing | none yet; scripts listen for the `cookie-consent-changed` event | yes |

The choice is stored in the `cookie_consent` cookie (`v1.necessary.analytics…`, 365 days) and
recorded in `cookie_consents` (hashed IP, user agent). Bump `CookieConsentManager::VERSION` to ask
everyone again. Visitors change their choice under *Cookie settings* in the footer, or in account
settings.

## Minors

- **Date of birth** is required to enter when the edition has a minimum age or any youth category.
- **Ages** are taken on the day of entering, in the edition's timezone.
- **Youth categories** accept only the edition's youth age range (default 12–17).
- **Under 18**: a parent or guardian must confirm by email before checkout. The confirmation link
  needs no account. Their name, email, the time, the IP address and the user agent are stored.
