<?php

require_once __DIR__.'/MarketingSupport.php';

use App\Actions\Marketing\ScheduleCampaign;
use App\Enums\CampaignSegment;
use App\Enums\CampaignStatus;
use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Jobs\SendCampaignBatch;
use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\Cart;
use App\Models\EmailLog;
use App\Models\EmailSuppression;
use App\Services\Mail\Unsubscribe;
use App\Services\Marketing\CampaignAudience;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/*
 * Phase 24: newsletter campaigns — segments, opt-outs, sending and stats.
 */

function campaign(CampaignSegment $segment, ?array $options = null, array $attributes = []): Campaign
{
    return Campaign::query()->create([
        'name' => 'Spring news', 'subject' => 'Hello {{name}}', 'body' => "# Hi {{name}}\n\nThe new edition is open.",
        'segment' => $segment, 'segment_options' => $options, ...$attributes,
    ]);
}

function audience(Campaign $campaign): array
{
    return app(CampaignAudience::class)->candidates($campaign->segment, $campaign->segment_options)->keys()->sort()->values()->all();
}

describe('segments', function () {
    it('selects confirmed newsletter subscribers only', function () {
        subscriber('Sub@Example.org');
        subscriber('pending@example.org', confirmed: false);
        subscriber('left@example.org', unsubscribed: true);

        expect(audience(campaign(CampaignSegment::Subscribers)))->toBe(['sub@example.org']);
    });

    it('finds last edition’s entrants who have not entered this one', function () {
        $e = marketingEditions();
        $back = photographer('back@example.org');
        $lapsed = photographer('lapsed@example.org');
        $draftOnly = photographer('draftonly@example.org');
        submittedEntry($back, $e['oldStreet']);
        submittedEntry($back, $e['street']);
        submittedEntry($lapsed, $e['oldStreet']);
        submittedEntry($draftOnly, $e['oldStreet']);
        submittedEntry($draftOnly, $e['street'], EntryStatus::Draft); // a draft is not an entry yet
        submittedEntry(photographer('newcomer@example.org'), $e['street']);

        expect(audience(campaign(CampaignSegment::LapsedEntrants)))->toBe(['draftonly@example.org', 'lapsed@example.org']);
    });

    it('finds accounts with an unpaid cart of the active edition', function () {
        $e = marketingEditions();
        $waiting = photographer('waiting@example.org');
        $cart = Cart::query()->forceCreate(['user_id' => $waiting->id, 'edition_id' => $e['current']->id]);
        $cart->items()->create(['entry_id' => submittedEntry($waiting, $e['street'], EntryStatus::InCart)->id]);
        Cart::query()->forceCreate(['user_id' => photographer('empty@example.org')->id, 'edition_id' => $e['current']->id]);
        $old = photographer('oldcart@example.org');
        Cart::query()->forceCreate(['user_id' => $old->id, 'edition_id' => $e['previous']->id])->items()->create(['entry_id' => submittedEntry($old, $e['oldStreet'], EntryStatus::InCart)->id]);

        expect(audience(campaign(CampaignSegment::UnpaidCarts)))->toBe(['waiting@example.org']);
    });

    it('selects by country and by category entered, leaving out staff, blocked and unverified accounts', function () {
        $e = marketingEditions();
        photographer('dhaka@example.org', attributes: ['country' => 'BD']);
        photographer('delhi@example.org', attributes: ['country' => 'IN']);
        photographer('paris@example.org', attributes: ['country' => 'FR']);
        photographer('blocked@example.org', attributes: ['country' => 'BD', 'blocked_at' => now()]);
        photographer('unverified@example.org', attributes: ['country' => 'BD', 'email_verified_at' => null]);
        opsStaff(Role::ContestManager)->forceFill(['country' => 'BD'])->save();

        expect(audience(campaign(CampaignSegment::Country, ['countries' => ['BD', 'IN']])))->toBe(['delhi@example.org', 'dhaka@example.org']);

        submittedEntry($street = photographer('street@example.org'), $e['street']);
        submittedEntry(photographer('nature@example.org'), $e['nature']);
        submittedEntry(photographer('streetdraft@example.org'), $e['street'], EntryStatus::Draft);

        expect(audience(campaign(CampaignSegment::Category, ['categories' => [$e['street']->id]])))->toBe([$street->email]);
    });
});

describe('opt-outs', function () {
    it('leaves out suppressed addresses and accounts that switched marketing email off', function () {
        photographer('yes@example.org', attributes: ['country' => 'BD']);
        photographer('no@example.org', marketing: false, attributes: ['country' => 'BD']);
        photographer('bounced@example.org', attributes: ['country' => 'BD']);
        photographer('listed@example.org', marketing: false, attributes: ['country' => 'BD']);
        EmailSuppression::suppress('bounced@example.org', 'hard_bounce', 'postmark', 'Mailbox does not exist');
        // Signed up for the newsletter: that is consent, even with the account switch off.
        subscriber('listed@example.org');

        $campaign = campaign(CampaignSegment::Country, ['countries' => ['BD']]);

        expect(app(CampaignAudience::class)->recipients($campaign)->keys()->sort()->values()->all())->toBe(['listed@example.org', 'yes@example.org']);
    });

    it('sends to the audience once, logs each outcome per campaign, and checks opt-outs again at send time', function () {
        photographer('yes@example.org', attributes: ['country' => 'BD']);
        $late = photographer('late@example.org', attributes: ['country' => 'BD']);
        photographer('no@example.org', marketing: false, attributes: ['country' => 'BD']);
        $campaign = campaign(CampaignSegment::Country, ['countries' => ['BD']]);

        app(ScheduleCampaign::class)->handle($campaign, null, opsStaff(Role::SuperAdmin));

        expect($campaign->fresh()->status)->toBe(CampaignStatus::Sent)
            ->and($campaign->fresh()->recipients)->toBe(2)
            ->and(EmailLog::query()->where('campaign_id', $campaign->id)->where('status', EmailStatus::Sent)->pluck('email')->sort()->values()->all())->toBe(['late@example.org', 'yes@example.org']);

        // A retried batch mails nobody twice; someone who opted out meanwhile is skipped and counted.
        $late->forceFill(['notification_preferences' => ['marketing' => false]])->save();
        SendCampaignBatch::dispatchSync($campaign, ['late@example.org' => ['name' => 'Late', 'locale' => null], 'yes@example.org' => ['name' => 'Yes', 'locale' => null]]);
        expect(EmailLog::query()->where('campaign_id', $campaign->id)->count())->toBe(2);

        $other = campaign(CampaignSegment::Country, ['countries' => ['BD']], ['name' => 'Second']);
        $other->forceFill(['status' => CampaignStatus::Sending])->save();
        SendCampaignBatch::dispatchSync($other, ['late@example.org' => ['name' => 'Late', 'locale' => null]]);

        expect($other->stats())->toMatchArray(['sent' => 0, 'skipped' => 1])
            ->and(EmailLog::query()->where('campaign_id', $other->id)->value('status'))->toBe(EmailStatus::OptedOut);
    });

    it('counts unsubscribes through a campaign’s own link, once per address', function () {
        photographer('reader@example.org', attributes: ['country' => 'BD']);
        $campaign = campaign(CampaignSegment::Country, ['countries' => ['BD']]);
        $url = app(Unsubscribe::class)->url('reader@example.org', EmailCategory::Marketing, $campaign->id);

        $this->get($url)->assertOk();
        expect($campaign->fresh()->unsubscribes)->toBe(0); // opening the page changes nothing

        $this->post($url)->assertOk();
        $this->post($url)->assertOk();

        expect($campaign->fresh()->unsubscribes)->toBe(1)
            ->and(app(Unsubscribe::class)->isOptedOut('reader@example.org', EmailCategory::Marketing))->toBeTrue();

        // A tampered campaign id breaks the signature.
        $this->post(str_replace('campaign='.$campaign->id, 'campaign=999', $url))->assertForbidden();
    });

    it('puts the campaign’s unsubscribe link and headers in every email', function () {
        $campaign = campaign(CampaignSegment::Subscribers);
        $mail = (new CampaignMail($campaign, ['name' => 'Rina']))->to('rina@example.org');

        expect($mail->rendered()->subject)->toBe('Hello Rina')
            ->and($mail->headers()->text)->toMatchArray([CampaignMail::HEADER_CAMPAIGN => (string) $campaign->id, 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'])
            ->and((string) $mail->render())->toContain('campaign='.$campaign->id);
        expect(URL::hasValidSignature(Request::create(trim($mail->headers()->text['List-Unsubscribe'], '<>'))))->toBeTrue();
    });
});

describe('admin', function () {
    it('creates a campaign, previews it, sends a test and schedules it for later', function () {
        Mail::fake();
        marketingEditions();
        subscriber('sub@example.org');
        $admin = opsStaff(Role::ContestManager);

        $this->actingAs($admin)->post(route('admin.campaigns.store'), [
            'name' => 'Entries open', 'subject' => 'Entries are open, {{name}}', 'body' => "# Hello {{name}}\n\n{{nope}}", 'segment' => 'subscribers',
        ])->assertSessionHasErrors('body');

        $this->post(route('admin.campaigns.store'), [
            'name' => 'Entries open', 'subject' => 'Entries are open, {{name}}', 'body' => "# Hello {{name}}\n\n[button url=\"{{site_url}}\"]Enter now[/button]", 'segment' => 'subscribers',
        ])->assertSessionHasNoErrors();
        $campaign = Campaign::query()->sole();

        $this->get(route('admin.campaigns.show', $campaign))->assertOk()->assertSee('Enter now')->assertSee('Send me a test');

        $this->post(route('admin.campaigns.test', $campaign))->assertSessionHas('status');
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $mail) => $mail->test && $mail->hasTo($admin->email));

        $this->post(route('admin.campaigns.schedule', $campaign), ['when' => 'later', 'scheduled_at' => now()->addDay()->setTimezone('Asia/Dhaka')->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        expect($campaign->fresh()->status)->toBe(CampaignStatus::Scheduled);
        Mail::assertNothingQueued();

        $this->travel(25)->hours();
        $this->artisan('campaigns:send')->assertSuccessful();

        expect($campaign->fresh()->status)->toBe(CampaignStatus::Sent);
        Mail::assertQueued(CampaignMail::class, fn (CampaignMail $mail) => ! $mail->test && $mail->hasTo('sub@example.org'));

        // Sent campaigns can no longer be edited; support may look but not change.
        $this->get(route('admin.campaigns.edit', $campaign))->assertForbidden();
        $this->actingAs(opsStaff(Role::Support))->get(route('admin.campaigns.index'))->assertForbidden();
    });

    it('refuses to send to an empty audience', function () {
        $campaign = campaign(CampaignSegment::Subscribers);

        $this->actingAs(opsStaff(Role::SuperAdmin))->post(route('admin.campaigns.schedule', $campaign), ['when' => 'now'])->assertSessionHasErrors('schedule');
        expect($campaign->fresh()->status)->toBe(CampaignStatus::Draft);
    });
});
