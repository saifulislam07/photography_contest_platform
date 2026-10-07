# Marketing tools (Phase 24)

**Admin → Marketing** (`marketing.view` to look, `marketing.manage` to change; contest managers and
super-admins). Photographers find *Invite friends*, *Share cards* and — for ambassadors —
*Ambassador* in their panel.

## Newsletter campaigns

A campaign is a subject and a Markdown body (same syntax as the email templates: headings, lists,
links, `[button url="…"]…[/button]`, `[panel]…[/panel]`; placeholders `{{name}}`, `{{site_name}}`,
`{{site_url}}`, `{{support_email}}`, `{{unsubscribe_url}}`) sent to one segment.

| Segment | Who |
|---|---|
| All newsletter subscribers | confirmed, not unsubscribed |
| Last edition's entrants who have not entered this one | a submitted entry in the edition before the active one, none in the active one |
| Accounts with an unpaid cart | an open cart of the active edition with entries in it |
| Accounts in chosen countries | photographer accounts by country |
| Accounts that entered chosen categories | a submitted entry in one of the categories |

Account segments take verified photographer accounts only (no staff, sponsor viewers, blocked or
deleted accounts).

**Opt-outs.** Marketing email is opt-in for accounts (*Settings → Email preferences*, off by
default); a newsletter or notify-me sign-up also counts as consent. The audience is filtered
against the suppression list and those preferences when the campaign starts, and again when each
email leaves (`MailDeliverySubscriber`). Every email carries a one-click unsubscribe link and
`List-Unsubscribe` headers.

**Sending.** *Preview* (sandboxed, sample name) → *Send me a test* → *Schedule* (now, or a time in
the active edition's timezone; `campaigns:send` runs every minute). `DispatchCampaign` resolves the
audience and queues batches (`notifications.announcement_batch_size`) on the `mail` queue behind
the `mail` rate limiter; each address is claimed once per campaign (`reminder_sends`), so retries
never send twice. The template `marketing.campaign` in *Emails → Templates* is only an on/off switch
for all campaigns.

**Stats** come from `email_logs.campaign_id`: sent, bounced (updated by the provider webhooks),
skipped at sending (opted out or suppressed meanwhile), and unsubscribed through the campaign's
own link (counted once per address). Open tracking is not used — no pixel is added.

## Referrals

Every account has a code (`users.referral_code`) and link `/r/{code}`. Opening it (signed out)
remembers the referrer in the session and the encrypted `referral` cookie (30 days) and shows the
invitation on the registration page.

1. **Sign-up** (email or Google): the new account gets a personal, single-use welcome coupon
   (*Referrals → New account discount*, default 10 %) and an email with the code.
2. **First paid order** (`OrderPaid`, real money only): the referrer gets a personal reward coupon
   (default 20 %) and an email. Later orders do not count. Coupons are for the active edition and
   valid for *Codes valid for* days (default 365).

Personal coupons (`coupons.user_id`) are "not found" for anyone else. The cart offers an
account's own unused codes.

**Self-referral checks** (`SelfReferralCheck`) — the referral is recorded as *Not eligible* with the
reason and no coupons are given:

| Reason | When |
|---|---|
| `same_person` | the same mailbox written differently (case, `+tags`, Gmail dots) |
| `same_ip` | signed up from the IP the referrer signed up or last signed in from (HMAC hashes) |
| `same_domain` | both on the same private email domain (public providers in `config/marketing.php` do not count) |
| `same_payment` | the first order was paid with a card or wallet the referrer has paid with (gateway-reported masked card number, wallet number or payer email, hashed) |

## Ambassadors

*Marketing → Ambassadors → New*: an existing photographer account (never staff), a page address,
headline, quote, portrait and an optional discount. The account gets the `ambassador` role and a
page at `/a/{code}`; sign-ups through it are referrals with `ambassador_id` (welcome coupon only if
the page has a discount; ambassadors are counted, not rewarded). The ambassador's dashboard shows
sign-ups, paying entrants and paid entries, by edition. Pausing a page makes it a 404; removing an
ambassador removes the role, and their past sign-ups stay recorded.

## Share cards

`GenerateShareCards` (media queue) draws, from the entry's watermarked public image and the site
colours, a **square 1080 × 1080** and a **landscape 1200 × 630** card:

| Card | When |
|---|---|
| I entered | the entry is submitted (paid) — queued the first time the photographer opens *Share cards*, so paying never waits on image work |
| Shortlisted / Finalist / Honorable mention | the result, **only once the edition's results are published** |
| Winner | an award, likewise after publishing — queued on `ResultsPublished` |

The embargo is checked when the job runs, not when it was queued; the panel and the download route
check it again. An entry that leaves the running (withdrawn, disqualified) loses its cards. Cards
live on the public disk under an unguessable path; *Share cards* in the panel shows them with
download, native share (Web Share API with the image where the browser supports it) and links.
