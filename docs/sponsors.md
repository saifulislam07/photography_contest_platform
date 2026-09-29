# Sponsors

Phase 19 adds the contest's sponsors: tiers and placements for each edition, logos on the site
and in emails, sponsor awards, anonymous exposure counts and a report login for each sponsor.

## Data

- **Sponsor** (`sponsors`): name, slug, website, a translatable description and a contact.
  Logos are stored with medialibrary in two collections: `logo` for light backgrounds and an
  optional `logo_dark`. Sponsors are shared across editions.
- **SponsorTier** (`sponsor_tiers`): one set per edition, for example Title partner, Gold,
  Silver or Media partner. Rank 1 is the top tier. Benefits are translatable.
- **EditionSponsor** (`edition_sponsor`): a sponsor in an edition. It stores the tier, the
  placements, whether the sponsor is visible, and the sort order.
- **Sponsor awards:** `prizes.sponsor_id` is a foreign key to `sponsors` and is set to null
  when the sponsor is deleted. The prize form has a *Sponsor award* select.
- **SponsorStat** (`sponsor_stats`): impressions and clicks per sponsor, edition, day and
  placement. Nothing about visitors is stored.

## Placements

| Value | Where |
|---|---|
| `home_strip` | a band on the home page |
| `footer` | "Our partners" in the site footer |
| `category_page` | a band on each category page |
| `prizes_page` | a band on the Prizes page, plus the sponsor's logo on sponsored prizes |
| `results_page` | the entrant's Results page, plus the logo on sponsored awards |
| `emails` | logos under every email |
| `sponsors_page` | the public `/sponsors` page. Every visible sponsor appears there, so it is not a toggle. |

- **Where it is managed:** Admin → *Sponsors* for the edition, where each sponsor gets a tier,
  placements, visibility and order. Global sponsors are under *All sponsors*.
- **How pages get the data:** the shared Inertia prop `sponsors` has the edition's visible
  sponsors, without websites or contact details. `SponsorDirectory` builds it and caches it
  for 10 minutes. Any change to a sponsor, tier or assignment clears the cache.

## Counting

Counting stores numbers only. No IP addresses, cookies or user IDs are recorded.

- **Clicks:** every logo links to `/go/s/{sponsor}/{placement}`. That route counts the click and
  redirects to the sponsor's website with `utm_source`, `utm_medium=sponsorship` and
  `utm_campaign={placement}`. Clicks are counted only when the sponsor is visible at that
  placement in the active edition.
- **Impressions on the site:** a strip that renders sends one `navigator.sendBeacon` to
  `/go/i` with its placement and the sponsors it showed. The route has no CSRF check and a
  throttle of 120 per minute. It counts only sponsors that are really shown at that placement.
- **Impressions in emails:** each email sent counts once for each sponsor with the `emails`
  placement.
- **Where the counts go:** with `SPONSOR_COUNTER=redis` (the default), each count is one
  `HINCRBY` on a Redis hash per day. `sponsors:flush-stats` runs daily at 00:10 and adds
  finished days to `sponsor_stats`; `--today` flushes today as well. It renames each hash
  before reading it, so counts that arrive meanwhile are not lost. With
  `SPONSOR_COUNTER=database`, counts go straight into the table. The tests use this mode.

## Reports

- **For staff:** Admin → Sponsors → *Report*. It shows impressions, clicks and CTR, the last 30
  days as a chart, and figures per placement and per month. It can be downloaded as a PDF for
  one edition.
- **For sponsors:** a person at the sponsor gets report access from the sponsor's page
  (`InviteSponsorViewer`). This gives them the `sponsor-viewer` role and a link to
  `users.sponsor_id`, and emails them a link to choose a password.
  - They sign in to `/sponsor` and see only their own report and PDF.
  - They cannot use the admin panel, other sponsors' reports or the photographer panel.
  - Addresses of staff members and judges cannot be used.

## Cloning an edition

*Clone to next year* has a checkbox that also copies the sponsor tiers and assignments. The
copied sponsors start hidden until the new deals are confirmed.
