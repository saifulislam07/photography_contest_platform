# Reports and analytics (Phase 23)

**Admin → Analytics** (`reports.view`; CSV downloads need `reports.export`). One edition at a
time, chosen at the top; everything comes from aggregate tables, never from entries, orders or
users, so the page stays fast however large an edition grows (≈ 0.1 s with 50,000 entries in
the test suite; the test fails above 1 s).

The finance view by date range (**Admin → Reports**, Phase 11) is unchanged.

## Aggregate tables

Built by `php artisan stats:build` — scheduled daily at 02:30, and on demand with
**Rebuild now** on the page (queued `BuildEditionStats`).

| Table | What | Notes |
|---|---|---|
| `daily_edition_stats` | per edition, local day, dimension and value: registrations, visitors, entries created, and per currency orders paid, paid entries, revenue, discounts, refunds | dimensions `total`, `country`, `category`, `coupon`, `gateway`, `source`, `campaign`; non-money figures sit on rows with currency `''` |
| `edition_stats` | per edition: season start, deadline, funnel, entrants, paying and returning users, paid and submitted entries, countries, visitors | distinct-user figures that cannot be added up from days |
| `daily_visitors` | unique visitors per day (site-wide) | from the visitor counter, see below |
| `user_attributions` | first-visit source of an account | see *Attribution* |

`stats:build` options: `--edition=ID` (repeatable), `--days=N` (rebuild the last N local days;
default 3, so late payments and refunds land on the right day), `--full` (every day). An edition
built for the first time is always rebuilt in full. Rebuilding deletes and re-inserts the days in
one transaction, so it can run any number of times.

**Days** are the edition's local days (UTC + the edition's offset in the middle of its season).
**Season**: from the *Announced* phase (else the opening of entries) to the entry deadline (start
of *Closed*), or until today while entries are open. Registrations and visitors on season days
count for the edition; orders and entries always belong to their own edition.

**Definitions**

- *Revenue*: totals of orders paid that day (including orders refunded later); refunds are
  counted on the day they were processed. Per category: entry fees before order discounts.
- *Paid entries*: entries in orders that took money.
- *Funnel*: accounts created during the season (staff and sponsor viewers left out) → verified
  their email → created an entry in the edition → had a cart item or an order → paid. Returning
  entrants who registered earlier are not in the funnel.
- *Returning entrants*: paying users of the edition who also paid in an earlier edition.
- *Entries per paying entrant*: paid entries ÷ paying users.
- Unknown values: country `??`, source `(unknown)`, campaign `(none)`.

## Dashboard sections (each with a CSV)

| Section | CSV key |
|---|---|
| Key figures (paid entries, paying entrants, entries per paying entrant, returning rate, new accounts, visitors) | `daily` (the season day by day) |
| Cumulative paid entries vs. up to three earlier editions, aligned on days before the deadline (−150 … +7) | `cumulative` |
| Registration funnel | `funnel` |
| Revenue by currency (gross, discounts, refunds, net) and by gateway | `currencies`, `gateways` |
| Entries by country — choropleth map + table | `countries` |
| Coupon performance — uses, entries, discount given, revenue | `coupons` |
| Categories — started, paid, fees | `categories` |
| Sources and campaigns — new accounts, paid orders, revenue | `sources`, `campaigns` |

CSVs are UTF-8 with a BOM (Excel), amounts in major units per currency, and cells starting with
`= + - @` are prefixed with `'` (formula injection). Each download is logged (`analytics_exported`).

The map is server-rendered SVG: `resources/data/world-map.php` holds one path per country
(Natural Earth 1:110m), generated once with `npm run build:world-map`
(`scripts/build-world-map.mjs`, dev dependencies only). Countries too small for that scale
(e.g. Singapore, Bahrain) appear only in the table.

## Visitors

`App\Http\Middleware\TrackVisit` counts public page views (not admin, judge, sponsor or
infrastructure routes, not crawlers): each session is remembered for two days as a hashed cache
key per day, and only the day's count is kept (`VisitorCounter`, any cache store). No cookie of
its own and no identifier is stored. `stats:build` copies the counts into `daily_visitors`.
"Visitors (season)" adds up daily unique visitors.

## Attribution

On the first page view of a session, `Attribution::capture()` records source, medium, campaign,
term, content (UTM parameters), the referring host and the landing path. Without UTM tags the
referrer decides: search engines → `organic`, social networks → `social`, other sites →
`referral`; nothing → `direct`. The first touch waits in the **session** until the visitor
decides on cookies:

- *analytics accepted* → stored in the encrypted `first_touch` cookie (90 days) and saved as the
  account's `user_attributions` row at registration (email or Google);
- *declined* → dropped; the account's source stays `(unknown)`.

Links in campaigns: `https://…/?utm_source=instagram&utm_medium=social&utm_campaign=finalists-reel`.

## Sponsor reports

The sponsor report (page and PDF) shows *The edition at a glance* — visitors during the season,
entries, countries — from `edition_stats`.
