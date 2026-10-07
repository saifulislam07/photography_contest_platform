<?php

namespace App\Services\Mail;

use App\Data\TemplateDefinition;
use App\Enums\EmailCategory;
use InvalidArgumentException;

/**
 * Every email the platform sends, with its built-in English text. The seeder
 * copies these into email_templates; admins edit the copies. A template that is
 * missing from the database falls back to the text here, so mail never breaks.
 *
 * Body syntax (see docs/email.md): Markdown, {{variables}}, and two shortcodes:
 *   [button url="{{order_url}}"]View your order[/button]
 *   [panel]Highlighted text[/panel]
 */
class TemplateCatalog
{
    /**
     * Available in every template (filled in by TemplateMailable).
     *
     * @var array<string, string>
     */
    public const GLOBAL_VARIABLES = [
        'site_name' => 'Photo Contest',
        'site_url' => 'https://example.com',
        'support_email' => 'support@example.com',
    ];

    /** @var array<string, TemplateDefinition>|null */
    private ?array $definitions = null;

    /**
     * @return array<string, TemplateDefinition>
     */
    public function all(): array
    {
        return $this->definitions ??= collect($this->define())->keyBy('key')->all();
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    public function get(string $key): TemplateDefinition
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Unknown email template [{$key}].");
    }

    /**
     * Template variables plus the global ones, with sample values for previews.
     *
     * @return array<string, string>
     */
    public function sampleData(string $key): array
    {
        $definition = $this->get($key);
        $samples = self::GLOBAL_VARIABLES + $definition->variables;

        if (! $definition->category->isTransactional()) {
            $samples['unsubscribe_url'] = 'https://example.com/email/unsubscribe';
        }

        return $samples;
    }

    /**
     * @return list<TemplateDefinition>
     */
    private function define(): array
    {
        $t = EmailCategory::Transactional;

        return [
            new TemplateDefinition('auth.verify_email', $t, 'Verify email address',
                'Sent after registration and after an email change.',
                ['name' => 'Ayesha Rahman', 'verify_url' => 'https://example.com/email/verify/1/abc'],
                'Verify your email address',
                <<<'MD'
                # Hello {{name}},

                Please confirm that this is your email address so you can enter {{site_name}}.

                [button url="{{verify_url}}"]Verify email address[/button]

                If you did not create an account, no further action is needed.
                MD),

            new TemplateDefinition('auth.reset_password', $t, 'Password reset',
                'The "forgot password" link.',
                ['name' => 'Ayesha Rahman', 'reset_url' => 'https://example.com/reset-password/abc', 'expires_minutes' => '60'],
                'Reset your password',
                <<<'MD'
                # Hello {{name}},

                We received a request to reset the password for your {{site_name}} account.

                [button url="{{reset_url}}"]Reset password[/button]

                This link expires in {{expires_minutes}} minutes. If you did not ask for a new password, you can ignore this email.
                MD),

            new TemplateDefinition('subscription.notify_confirm', $t, 'Notify-me confirmation',
                'Double opt-in for "tell me when entries open".',
                ['confirm_url' => 'https://example.com/notify/confirm/abc'],
                'Confirm your {{site_name}} notification',
                <<<'MD'
                # Confirm your notification

                You asked us to tell you when entries open for {{site_name}}. Please confirm your email address:

                [button url="{{confirm_url}}"]Confirm my email[/button]

                If you did not ask for this, you can ignore this email — you will not be added.
                MD),

            new TemplateDefinition('subscription.newsletter_confirm', $t, 'Newsletter confirmation',
                'Double opt-in for the newsletter.',
                ['confirm_url' => 'https://example.com/newsletter/confirm/abc'],
                'Confirm your {{site_name}} newsletter subscription',
                <<<'MD'
                # Confirm your subscription

                Please confirm that you want to receive the {{site_name}} newsletter:

                [button url="{{confirm_url}}"]Confirm my email[/button]

                If you did not ask for this, you can ignore this email — you will not be added.
                MD),

            new TemplateDefinition('contact.received', $t, 'Contact form (to support)',
                'A contact form message, sent to the support address. Reply-To is the sender.',
                ['sender_name' => 'Karim Ahmed', 'sender_email' => 'karim@example.com', 'message_subject' => 'Question about series entries', 'message' => "Hello,\nCan a series include a diptych?", 'admin_url' => 'https://example.com/admin/contact-messages/1'],
                '[Contact] {{message_subject}}',
                <<<'MD'
                # {{message_subject}}

                **From:** {{sender_name}} ({{sender_email}})

                [panel]{{message}}[/panel]

                Reply to this email to answer the sender.

                [button url="{{admin_url}}"]Open in admin[/button]
                MD),

            new TemplateDefinition('payment.received', $t, 'Payment received',
                'Payment confirmation; the invoice PDF is attached.',
                ['name' => 'Ayesha Rahman', 'order_number' => 'PC27-000042', 'total' => '৳2,400.00', 'entry_count' => '3', 'order_url' => 'https://example.com/account/orders/42'],
                'Payment received — order {{order_number}}',
                <<<'MD'
                # Thank you — payment received

                Hello {{name}}, we received {{total}} for order {{order_number}}. Your {{entry_count}} entries are submitted and will go to the jury.

                Your invoice is attached.

                [button url="{{order_url}}"]View your order[/button]

                Good luck!
                MD),

            new TemplateDefinition('payment.failed', $t, 'Payment failed',
                'The gateway declined the payment; the entries are back in the cart.',
                ['name' => 'Ayesha Rahman', 'order_number' => 'PC27-000042', 'total' => '৳2,400.00', 'retry_url' => 'https://example.com/account/cart'],
                'Your payment did not go through — order {{order_number}}',
                <<<'MD'
                # Your payment did not go through

                Hello {{name}}, the payment of {{total}} was not completed, so no money was taken. Your entries are safe in your cart.

                [button url="{{retry_url}}"]Try again[/button]

                If this keeps happening, try another payment method or contact us at {{support_email}}.
                MD),

            new TemplateDefinition('refund.processed', $t, 'Refund processed',
                'A refund went through; the credit note PDF is attached.',
                ['name' => 'Ayesha Rahman', 'order_number' => 'PC27-000042', 'amount' => '৳800.00', 'order_url' => 'https://example.com/account/orders/42'],
                'Refund processed — order {{order_number}}',
                <<<'MD'
                # Refund processed

                Hello {{name}}, we refunded {{amount}} for order {{order_number}}. Depending on your bank or wallet it can take a few days to appear.

                The credit note is attached.

                [button url="{{order_url}}"]View your order[/button]
                MD),

            new TemplateDefinition('entry.submitted', $t, 'Submission confirmation',
                'Lists the entries that were submitted with a paid (or free) order.',
                ['name' => 'Ayesha Rahman', 'edition_name' => 'Photo Contest 2027', 'entry_count' => '2', 'entries' => 'E27-7K3QX9 — Monsoon Market (Street)', 'entries_url' => 'https://example.com/account/entries'],
                'Your entries for {{edition_name}} are submitted',
                <<<'MD'
                # Your entries are in

                Hello {{name}}, these {{entry_count}} entries are submitted to {{edition_name}}:

                {{entries}}

                You can follow them in your account. We will let you know when the results are out.

                [button url="{{entries_url}}"]My entries[/button]
                MD),

            new TemplateDefinition('reminder.deadline', EmailCategory::Reminders, 'Deadline reminder',
                'Sent before entries close (offsets in config/notifications.php) to opted-in users with drafts or an unpaid cart, and to past entrants who have not entered yet.',
                ['name' => 'Ayesha Rahman', 'edition_name' => 'Photo Contest 2027', 'deadline' => '31 March 2027, 23:59 (Asia/Dhaka)', 'time_left' => '48 hours', 'draft_count' => '2', 'entries_url' => 'https://example.com/account/entries', 'cart_url' => 'https://example.com/account/cart'],
                '{{time_left}} left to enter {{edition_name}}',
                <<<'MD'
                # Entries close in {{time_left}}

                Hello {{name}}, {{edition_name}} closes for entries on **{{deadline}}**.

                If you have drafts or entries waiting in your cart, finish and pay for them before the deadline — unpaid entries are not judged.

                [button url="{{entries_url}}"]Go to my entries[/button]
                MD),

            new TemplateDefinition('reminder.price_increase', EmailCategory::Reminders, 'Price increase reminder',
                'Sent before the entry fee goes up (start of the regular and late periods).',
                ['name' => 'Ayesha Rahman', 'edition_name' => 'Photo Contest 2027', 'increase_at' => '1 February 2027, 00:00 (Asia/Dhaka)', 'time_left' => '24 hours', 'next_period' => 'Regular', 'fees_url' => 'https://example.com/fees-and-deadlines', 'entries_url' => 'https://example.com/account/entries'],
                'Entry fees for {{edition_name}} go up in {{time_left}}',
                <<<'MD'
                # Lower fees end in {{time_left}}

                Hello {{name}}, the current entry fee for {{edition_name}} ends on **{{increase_at}}**, when the {{next_period}} price starts.

                Pay for your entries before then to keep the lower price.

                [button url="{{entries_url}}"]Finish my entries[/button]

                [See all fees and deadlines]({{fees_url}})
                MD),

            new TemplateDefinition('reminder.cart_abandoned', EmailCategory::Reminders, 'Abandoned cart',
                'One email when a cart with entries has not been paid for 24 hours.',
                ['name' => 'Ayesha Rahman', 'edition_name' => 'Photo Contest 2027', 'item_count' => '3', 'cart_url' => 'https://example.com/account/cart', 'deadline' => '31 March 2027, 23:59 (Asia/Dhaka)'],
                'Your {{edition_name}} entries are waiting in your cart',
                <<<'MD'
                # Your entries are not submitted yet

                Hello {{name}}, you have {{item_count}} entries in your cart for {{edition_name}}. They go to the jury only after payment.

                [button url="{{cart_url}}"]Complete payment[/button]

                Entries close on {{deadline}}.
                MD),

            new TemplateDefinition('edition.announced', EmailCategory::Marketing, 'Edition announced',
                'Sent to the notify-me list and newsletter subscribers when an edition is announced.',
                ['edition_name' => 'Photo Contest 2027', 'opens_at' => '1 January 2027 (Asia/Dhaka)', 'deadline' => '31 March 2027, 23:59 (Asia/Dhaka)', 'edition_url' => 'https://example.com'],
                '{{edition_name}} is announced',
                <<<'MD'
                # {{edition_name}} is here

                You asked us to let you know: {{edition_name}} is announced. Entries open on **{{opens_at}}** and close on {{deadline}}.

                [button url="{{edition_url}}"]See categories and prizes[/button]
                MD),

            new TemplateDefinition('entry.rejected', $t, 'Entry rejected',
                'Staff rejected a submitted entry (Admin → Entries). The reason is written by staff.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market', 'category' => 'Street', 'reason' => 'The image does not fit the category brief.', 'entries_url' => 'https://example.com/account/entries'],
                'Your entry {{entry_code}} was not accepted',
                <<<'MD'
                # Your entry was not accepted

                Hello {{name}}, after review your entry "{{entry_title}}" ({{entry_code}}) in {{category}} was not accepted:

                [panel]{{reason}}[/panel]

                If you think this is a mistake, reply to this email or contact us at {{support_email}}.

                [button url="{{entries_url}}"]My entries[/button]
                MD),

            new TemplateDefinition('entry.disqualified', $t, 'Entry disqualified',
                'Staff disqualified an entry for breaking the rules.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market', 'category' => 'Street', 'reason' => 'The original file could not be verified.', 'entries_url' => 'https://example.com/account/entries'],
                'Your entry {{entry_code}} has been disqualified',
                <<<'MD'
                # Your entry has been disqualified

                Hello {{name}}, your entry "{{entry_title}}" ({{entry_code}}) in {{category}} has been disqualified:

                [panel]{{reason}}[/panel]

                You can appeal by replying to this email or writing to {{support_email}}.
                MD),

            new TemplateDefinition('entry.restored', $t, 'Entry restored',
                'A rejected, disqualified or withdrawn entry is back in the competition.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market', 'category' => 'Street', 'reason' => 'Reviewed again after your message.', 'entries_url' => 'https://example.com/account/entries'],
                'Your entry {{entry_code}} is back in the competition',
                <<<'MD'
                # Good news

                Hello {{name}}, your entry "{{entry_title}}" ({{entry_code}}) in {{category}} is back in the competition.

                [panel]{{reason}}[/panel]

                [button url="{{entries_url}}"]My entries[/button]
                MD),

            new TemplateDefinition('entry.withdrawn', $t, 'Entry withdrawn',
                'Confirms that an entry was withdrawn at the entrant\'s request.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market', 'category' => 'Street', 'reason' => 'Requested by the entrant by email.', 'entries_url' => 'https://example.com/account/entries'],
                'Your entry {{entry_code}} has been withdrawn',
                <<<'MD'
                # Entry withdrawn

                Hello {{name}}, as you asked, your entry "{{entry_title}}" ({{entry_code}}) in {{category}} has been withdrawn and will not be judged.

                [panel]{{reason}}[/panel]

                Refunds follow the contest rules; we will contact you if one applies.
                MD),

            new TemplateDefinition('guardian.consent_request', $t, 'Parental consent request',
                'Sent to the parent or guardian named by an entrant under 18; they confirm from the link.',
                ['guardian_name' => 'Nasrin Rahman', 'entrant_name' => 'Arif Rahman', 'edition_name' => 'Photo Contest 2027', 'confirm_url' => 'https://example.com/guardian-consent/abc', 'rules_url' => 'https://example.com/rules'],
                '{{entrant_name}} asks for your consent to enter {{edition_name}}',
                <<<'MD'
                # Your consent is needed

                Hello {{guardian_name}}, {{entrant_name}} would like to enter {{edition_name}}. Because they are under 18, they need the agreement of a parent or legal guardian, and they named you.

                [button url="{{confirm_url}}"]Review and give consent[/button]

                You can read the [contest rules]({{rules_url}}) first. If you do not know {{entrant_name}} or do not agree, ignore this email — nothing happens without your consent.
                MD),

            new TemplateDefinition('privacy.export_ready', $t, 'Data export ready',
                'The copy of their data a user asked for can be downloaded.',
                ['name' => 'Ayesha Rahman', 'download_url' => 'https://example.com/account/privacy/exports/1', 'expires_at' => 'Oct 12, 2026'],
                'Your data export is ready',
                <<<'MD'
                # Your data is ready

                Hello {{name}}, the copy of your data you asked for is ready. Sign in to download it; the file and the image links in it work until **{{expires_at}}**.

                [button url="{{download_url}}"]Download my data[/button]

                If you did not ask for this, change your password and contact us at {{support_email}}.
                MD),

            new TemplateDefinition('privacy.deletion_scheduled', $t, 'Account deletion scheduled',
                'Confirms a deletion request and how to cancel it during the grace period.',
                ['name' => 'Ayesha Rahman', 'deletion_date' => 'Oct 19, 2026', 'settings_url' => 'https://example.com/account/settings'],
                'Your account will be deleted on {{deletion_date}}',
                <<<'MD'
                # Your account is scheduled for deletion

                Hello {{name}}, as you asked, your account will be deleted on **{{deletion_date}}**. Until then you can change your mind.

                [button url="{{settings_url}}"]Cancel the deletion[/button]

                If you did not ask for this, sign in and cancel it straight away, then change your password.
                MD),

            new TemplateDefinition('privacy.deletion_completed', $t, 'Account deleted',
                'The last email to a user, sent when their deletion has been carried out.',
                ['name' => 'Ayesha Rahman', 'kept_records' => 'Nothing about you is kept.'],
                'Your account has been deleted',
                <<<'MD'
                # Your account has been deleted

                Hello {{name}}, your account and personal data have been deleted.

                {{kept_records}}

                Thank you for taking part in {{site_name}}.
                MD),

            new TemplateDefinition('sponsor.invitation', $t, 'Sponsor report access',
                'Gives a sponsor\'s contact a login to their own exposure report (impressions, clicks, PDF).',
                ['name' => 'Nadia Karim', 'sponsor_name' => 'Lumen Optics', 'action_url' => 'https://example.com/reset-password/abc', 'action_label' => 'Choose your password'],
                'Your sponsor report for {{sponsor_name}}',
                <<<'MD'
                # Your sponsor report

                Hello {{name}}, thank you for supporting the contest. You can now follow how {{sponsor_name}} is seen on our site and in our emails — impressions and clicks per placement, updated daily, with a PDF report per edition.

                [button url="{{action_url}}"]{{action_label}}[/button]

                The report shows counts only; no visitor data is collected.
                MD),

            new TemplateDefinition('judge.invitation', $t, 'Judge invitation',
                'Invites someone to the jury of an edition. New accounts get a link to choose a password; two-factor setup follows on first sign-in.',
                ['name' => 'Tanvir Hasan', 'edition_name' => 'Photo Contest 2027', 'role' => 'a member of the jury', 'action_url' => 'https://example.com/reset-password/abc', 'action_label' => 'Choose your password'],
                'You are invited to judge {{edition_name}}',
                <<<'MD'
                # Welcome to the jury

                Hello {{name}}, we would be honoured to have you as {{role}} of {{edition_name}}.

                [button url="{{action_url}}"]{{action_label}}[/button]

                For the security of the entries, judges sign in with two-factor authentication — you will set it up with an authenticator app the first time you sign in. Judging is blind: you will never see who made an image.

                We will email you when your first round opens. Questions? Write to {{support_email}}.
                MD),

            new TemplateDefinition('judging.round_opened', $t, 'Judging round opened',
                'Sent to each judge with entries in a round when the round opens.',
                ['name' => 'Tanvir Hasan', 'round_name' => 'Street — screening', 'edition_name' => 'Photo Contest 2027', 'category' => 'Street', 'entry_count' => '240', 'closes_at' => '20 April 2027, 23:59 (Asia/Dhaka)', 'judging_url' => 'https://example.com/judge'],
                '{{round_name}} is open for judging',
                <<<'MD'
                # A judging round is open

                Hello {{name}}, **{{round_name}}** ({{category}}, {{edition_name}}) is open. You have **{{entry_count}}** entries to judge.

                Please finish by **{{closes_at}}**.

                [button url="{{judging_url}}"]Start judging[/button]

                If you know an entrant or recognise an entry, declare a conflict of interest in the judging area instead of scoring it.
                MD),

            new TemplateDefinition('export.ready', $t, 'Export ready (staff)',
                'Tells a staff member that the report or export they asked for can be downloaded.',
                ['name' => 'Farhana Akter', 'export_name' => 'Paid orders (1 Jan 2027 – 31 Jan 2027)', 'rows' => '1,284', 'download_url' => 'https://example.com/admin/exports/abc/download'],
                'Your export is ready: {{export_name}}',
                <<<'MD'
                # Your export is ready

                Hello {{name}}, "{{export_name}}" ({{rows}} rows) has been generated.

                [button url="{{download_url}}"]Download[/button]

                The link works only when you are signed in to the admin panel. Exports are deleted after 7 days.
                MD),

            // Phase 18: each entrant's personal results, once the embargo lifts.
            new TemplateDefinition('results.published', EmailCategory::Results, 'Your results',
                'Sent to every entrant when the results of an edition are published: the stage each of their entries reached.',
                ['name' => 'Ayesha Rahman', 'edition_name' => 'Photo Contest 2027', 'entries' => '“Monsoon Market” (Street) — Shortlisted', 'results_url' => 'https://example.com/account/results'],
                'Your {{edition_name}} results',
                <<<'MD'
                # The results are out

                Hello {{name}}, the jury has finished and the {{edition_name}} results are published. Here is how your photographs did:

                {{entries}}

                [button url="{{results_url}}"]See your results[/button]

                Thank you for taking part — every entry was seen by the jury.
                MD),

            new TemplateDefinition('results.winner', $t, 'Congratulations to a winner',
                'Sent to entrants whose entry won an award, with the link to enter payment details for cash prizes.',
                ['name' => 'Ayesha Rahman', 'edition_name' => 'Photo Contest 2027', 'awards' => 'Street — First Prize — “Monsoon Market”', 'payout_url' => 'https://example.com/account/payouts/1'],
                'Congratulations — you are an award winner of {{edition_name}}',
                <<<'MD'
                # Congratulations!

                Hello {{name}}, the jury of {{edition_name}} has chosen your work:

                {{awards}}

                If your award includes prize money, please tell us how to pay you:

                [button url="{{payout_url}}"]Enter your payment details[/button]

                Your certificate will be in your account shortly.
                MD),

            new TemplateDefinition('payout.status', $t, 'Prize payout update',
                'Sent to a winner whenever the status of their prize payment changes.',
                ['name' => 'Ayesha Rahman', 'prize' => 'Street — First Prize', 'amount' => '$1,500.00', 'status' => 'Paid', 'reference' => 'TRX-20271104-001', 'message' => '', 'payout_url' => 'https://example.com/account/payouts/1'],
                'Your prize payment: {{status}}',
                <<<'MD'
                # Your prize payment

                Hello {{name}}, the payment of your prize **{{prize}}** ({{amount}}) is now: **{{status}}**.

                Reference: {{reference}}

                {{message}}

                [button url="{{payout_url}}"]See the details[/button]
                MD),

            new TemplateDefinition('verification.requested', $t, 'Verification request',
                'Asks a shortlisted entrant for proof (original / RAW files, releases) by a due date.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market', 'deadline' => '15 May 2027, 23:59 (Asia/Dhaka)', 'items' => 'RAW file', 'message' => 'Please include the frames before and after.', 'upload_url' => 'https://example.com/account/verification/1'],
                'Action needed: verify your entry {{entry_code}}',
                <<<'MD'
                # Your entry is shortlisted

                Hello {{name}}, congratulations — "{{entry_title}}" ({{entry_code}}) is shortlisted. Before we can confirm the result, please send us by **{{deadline}}**:

                {{items}}

                {{message}}

                [button url="{{upload_url}}"]Send the files[/button]

                Entries that are not verified in time may be disqualified.
                MD),

            new TemplateDefinition('verification.accepted', $t, 'Verification accepted',
                'The files sent for a shortlisted entry confirm it.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market'],
                'Your entry {{entry_code}} is verified',
                <<<'MD'
                # Thank you — your entry is verified

                Hello {{name}}, we checked the files you sent for "{{entry_title}}" ({{entry_code}}). Everything is in order.

                We will let you know when the results are published.
                MD),

            new TemplateDefinition('appeal.decided', $t, 'Appeal decided',
                'The decision on an entrant\'s appeal against a disqualification.',
                ['name' => 'Ayesha Rahman', 'entry_code' => 'E27-7K3QX9', 'entry_title' => 'Monsoon Market', 'outcome' => 'Your appeal was upheld and the entry is back in the competition.', 'decision' => 'The frames you sent show the scene was not staged.'],
                'Your appeal for {{entry_code}} has been decided',
                <<<'MD'
                # Your appeal has been decided

                Hello {{name}}, we reviewed your appeal for "{{entry_title}}" ({{entry_code}}).

                **{{outcome}}**

                [panel]{{decision}}[/panel]

                This decision is final.
                MD),

            // Phase 21: press access to the high-resolution downloads.
            new TemplateDefinition('press.request_received', $t, 'Press request received',
                'Confirms a journalist\'s request for the press downloads.',
                ['name' => 'Maya Lin', 'outlet' => 'The Daily Frame'],
                'We received your press request',
                <<<'MD'
                # Thank you, {{name}}

                We received your request for access to the {{site_name}} press downloads for {{outlet}}.

                Our team reviews requests within two working days. You will get an email with your personal download link once it is approved.
                MD),

            new TemplateDefinition('press.request_staff', $t, 'New press request (staff)',
                'Tells the press office that a journalist asked for the press downloads.',
                ['name' => 'Maya Lin', 'outlet' => 'The Daily Frame', 'email' => 'maya@dailyframe.example', 'website' => 'https://dailyframe.example', 'message' => 'Feature on this year\'s winners.', 'admin_url' => 'https://example.com/admin/press/requests'],
                '[Press] {{name}} — {{outlet}}',
                <<<'MD'
                # New press request

                **{{name}}**, {{outlet}} ({{email}})

                {{website}}

                [panel]{{message}}[/panel]

                [button url="{{admin_url}}"]Review in admin[/button]
                MD),

            new TemplateDefinition('press.access_granted', $t, 'Press access approved',
                'The journalist\'s personal link to the high-resolution press downloads.',
                ['name' => 'Maya Lin', 'outlet' => 'The Daily Frame', 'access_url' => 'https://example.com/press/access/1?signature=abc', 'expires_on' => 'Mon, Dec 7, 2026'],
                'Your access to the {{site_name}} press downloads',
                <<<'MD'
                # Welcome, {{name}}

                Your request for {{outlet}} is approved. This link opens the high-resolution award images and the press kit:

                [button url="{{access_url}}"]Open the press downloads[/button]

                The link is personal and works until {{expires_on}}. Please credit every image as shown next to it.
                MD),

            new TemplateDefinition('press.request_declined', $t, 'Press request declined',
                'Sent when staff decline a request for the press downloads.',
                ['name' => 'Maya Lin', 'outlet' => 'The Daily Frame', 'note' => 'We can only give access to accredited media.'],
                'Your {{site_name}} press request',
                <<<'MD'
                # Hello {{name}},

                Thank you for your interest in {{site_name}}. We cannot give {{outlet}} access to the press downloads at the moment.

                [panel]{{note}}[/panel]

                The press releases and low-resolution images on our press page remain available to everyone.
                MD),

            // Phase 22: People's Choice public voting.
            new TemplateDefinition('voting.confirm_vote', $t, 'Confirm a public vote',
                'The link a voter must open before their People\'s Choice vote counts.',
                ['round_name' => 'People\'s Choice 2027', 'entry_title' => 'Monsoon Market', 'confirm_url' => 'https://example.com/vote/confirm/abc', 'hours' => '24'],
                'Confirm your vote for “{{entry_title}}”',
                <<<'MD'
                # One more step

                You asked to vote for **“{{entry_title}}”** in {{round_name}}. Your vote counts once you confirm it:

                [button url="{{confirm_url}}"]Confirm my vote[/button]

                The link works for {{hours}} hours. If you did not ask to vote, ignore this email — nothing is counted without your confirmation, and we keep no copy of your address.
                MD),

            new TemplateDefinition('voting.entry_in_pool', EmailCategory::Results, 'Your photograph is in the public vote',
                'Sent to photographers whose entries are in a People\'s Choice vote when it opens, with the links to share.',
                ['name' => 'Ayesha Rahman', 'round_name' => 'People\'s Choice 2027', 'entries' => '“Monsoon Market” (Street) — https://example.com/vote/peoples-choice-2027/PC27-0042', 'vote_url' => 'https://example.com/vote/peoples-choice-2027/PC27-0042', 'closes_on' => '30 November 2027, 23:59 (Asia/Dhaka)'],
                'Your work is in {{round_name}}',
                <<<'MD'
                # The public can now vote

                Hello {{name}}, your work is part of **{{round_name}}** — the public vote for the People's Choice award:

                {{entries}}

                [button url="{{vote_url}}"]See your entry[/button]

                Share your link with friends and followers. Every voter confirms their vote by email, and each person can vote once per category. Voting closes on {{closes_on}}.
                MD),

            // Phase 24: newsletter campaigns and referrals.
            new TemplateDefinition('marketing.campaign', EmailCategory::Marketing, 'Newsletter campaign',
                'Newsletter campaigns (Admin → Marketing → Campaigns) bring their own subject and text; only this template\'s on/off switch is used — switching it off stops all campaign sending.',
                ['name' => 'Ayesha', 'subject' => 'Entries are open', 'body' => 'The new edition is open for entries.'],
                '{{subject}}',
                <<<'MD'
                {{body}}
                MD),

            new TemplateDefinition('referral.welcome', $t, 'Referral discount for a new account',
                'Sent when someone signs up through a friend\'s referral link or an ambassador page, with their personal discount code.',
                ['name' => 'Ayesha Rahman', 'referrer' => 'Rina', 'percent' => '10', 'code' => 'WELCOME-7KQ2M', 'expires_on' => '30 November 2027', 'entries_url' => 'https://example.com/account/entries/new'],
                'Your {{percent}}% welcome discount',
                <<<'MD'
                # Welcome, {{name}}

                {{referrer}} invited you to {{site_name}}. Here is {{percent}}% off your first entries — the code is yours alone:

                [panel]{{code}}[/panel]

                Enter it in your cart before you pay. It works until {{expires_on}}.

                [button url="{{entries_url}}"]Start an entry[/button]
                MD),

            new TemplateDefinition('referral.rewarded', $t, 'Referral reward',
                'Sent to the referrer once the friend they invited has paid for their first entries.',
                ['name' => 'Rina Chowdhury', 'friend' => 'Ayesha', 'percent' => '20', 'code' => 'THANKS-9PX4D', 'expires_on' => '30 November 2027', 'referrals_url' => 'https://example.com/account/referrals'],
                'Thank you — {{percent}}% off for you',
                <<<'MD'
                # Thank you, {{name}}

                {{friend}} has entered {{site_name}} through your link. As a thank-you, here is {{percent}}% off your next entries:

                [panel]{{code}}[/panel]

                The code is yours alone and works until {{expires_on}}.

                [button url="{{referrals_url}}"]See your referrals[/button]
                MD),
        ];
    }
}
