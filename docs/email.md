# Email

Every email is an admin-editable template (Admin → Emails). Code decides *when* an email goes
out and fills in the variables; admins decide *what it says*.

## Templates

- Built-in text for every email lives in `App\Services\Mail\TemplateCatalog`. `EmailTemplateSeeder`
  (and `php artisan emails:sync-templates`, run it after deploys that add emails) copies missing
  templates into `email_templates`. Text an admin edited is never overwritten. A template missing
  from the database is sent with the built-in text.
- Subject and body are translatable (`config('contest.locales')`); an empty translation falls back
  to the default locale, then to the built-in text.
- Mailables extend `App\Mail\TemplateMailable` (`templateKey()` + `variables()`). Ad-hoc sends use
  `App\Mail\TemplateMail($key, $variables)`.

### Syntax

Markdown plus:

| | |
|---|---|
| `{{name}}` | a variable (see the list next to the editor). Unknown variables render as nothing and are rejected on save. |
| `[button url="{{order_url}}"]View your order[/button]` | a brand-coloured button |
| `[panel]…[/panel]` | a highlighted box |

Rendering (`App\Services\Mail\TemplateRenderer`) is plain string substitution — no Blade, no PHP.
Values are HTML- and Markdown-escaped, so a name like `<b>**x**</b>` shows literally. Variables named
`*_url` only accept `http(s)` URLs. List values (e.g. the submitted entries) become bullet lists.
The branded layout (`resources/views/mail/template.blade.php`, theme `brand`) takes the site name,
logo and primary colour from Settings → General / Branding.

## Categories and opt-out

| Category | Sent to | Opt-out |
|---|---|---|
| Transactional (receipts, confirmations, password, verification) | always | none — ignores preferences |
| Reminders (deadline, price increase, abandoned cart) | users with *reminders* on | yes |
| Results | users with *results* on | yes |
| Announcements & marketing | notify-me list and newsletter subscribers | yes |

Optional categories carry a signed, non-expiring unsubscribe link (`/email/unsubscribe/{category}`)
and `List-Unsubscribe` / `List-Unsubscribe-Post` headers (RFC 8058 one-click; the route is
CSRF-exempt). Unsubscribing switches the preference off for a registered user; for marketing it also
takes the address off the newsletter and notify-me lists. A confirmed newsletter/notify-me sign-up
counts as consent for announcements even while an account's marketing switch is off.

## Sending pipeline

1. All mail is queued on `mail` with the `RateLimited('mail')` job middleware
   (`MAIL_RATE_LIMIT_PER_MINUTE`, shared by all workers). Over the limit, jobs are released and
   retried for up to `notifications.retry_for_hours`.
2. Just before sending, `App\Listeners\MailDeliverySubscriber` stops the email if the address is
   suppressed, the template is switched off (non-transactional only) or the recipient opted out.
3. Every outcome is written to `email_logs` (sent, suppressed, opted out, template off; bounced and
   complained arrive later by webhook). Admin → Emails → Delivery log.

## Scheduled emails

`reminders:send` runs hourly (safe to rerun):

- **Deadline** — offsets `notifications.reminders.deadline_offsets` (default 168/48/24 h) before
  entries close (start of the *closed* phase).
- **Price increase** — offsets `price_increase_offsets` (72/24 h) before the regular and late
  periods start, if the edition has fees for that period.
- Audience for both: verified users with reminders on who have unfinished entries (draft, in cart,
  awaiting payment) in the edition, or who entered an earlier edition but not this one.
- **Abandoned cart** — one email per cart with unpaid entries older than
  `abandoned_cart_after_hours` (24 h) while entries are open.

Only the smallest due offset is sent, so a scheduler outage never produces a burst of stale
reminders. `reminder_sends` (unique email + key) makes every reminder at-most-once per address.

**Edition announced** — when an edition's phase becomes *announced* (`EditionPhaseChanged`), the
confirmed notify-me list and active newsletter subscribers (one email per address, suppressed
addresses skipped) are mailed in batches of `announcement_batch_size`, each in its own locale.
Re-announcing never mails anyone twice.

**Submission confirmation** — on `OrderPaid`, next to the payment receipt.

Phase 17 (verification request) and Phase 18 (results published) have their templates already; send
them with `TemplateMail('verification.requested', …)` / `TemplateMail('results.published', …)`.

## Bounces and complaints

Hard bounces and spam complaints put the address on the suppression list (`email_suppressions`);
nothing is sent to it any more, including receipts. Soft bounces are only logged. Admins can block
or release addresses under Admin → Emails → Suppressions.

Set `MAIL_WEBHOOK_SECRET` to a long random string, then:

- **Postmark** — Servers → your server → Webhooks → add
  `https://postmark:SECRET@your-site/webhooks/mail/postmark` with *Bounce* and *Spam complaint*
  enabled (the secret is checked as the basic-auth password).
- **Mailgun** — Sending → Webhooks → *Permanent failure*, *Temporary failure* and *Spam complaints*
  → `https://your-site/webhooks/mail/mailgun`. Use the domain's *HTTP webhook signing key* as
  `MAIL_WEBHOOK_SECRET`; signatures older than 5 minutes are rejected.

Requests without a valid secret or signature get 401 and change nothing.
