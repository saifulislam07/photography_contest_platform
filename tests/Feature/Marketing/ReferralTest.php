<?php

require_once __DIR__.'/MarketingSupport.php';

use App\Enums\ReferralStatus;
use App\Enums\Role;
use App\Events\OrderPaid;
use App\Mail\TemplateMail;
use App\Models\Ambassador;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\User;
use App\Settings\MarketingSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Phase 24: referral links, rewards, self-referral checks and ambassadors.
 */

beforeEach(function () {
    Mail::fake();
});

/**
 * Opens a referral link and registers, from the given IP address.
 */
function signUpThrough(string $link, string $email, string $ip = '198.51.100.20'): User
{
    test()->withServerVariables(['REMOTE_ADDR' => $ip])->get($link);
    test()->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('register.store'), [
        'name' => 'Nadia Islam', 'email' => $email, 'country' => 'BD',
        'password' => 'secret-password', 'password_confirmation' => 'secret-password', 'terms' => true,
    ])->assertSessionHasNoErrors();
    auth()->logout();

    return User::query()->where('email', $email)->sole();
}

function referrer(string $email = 'rina@studio.example', string $ip = '203.0.113.7'): User
{
    return photographer($email, attributes: ['signup_ip_hash' => ipHash($ip)]);
}

describe('referrals', function () {
    it('gives the new account a personal discount and the referrer a reward only once the first order is paid', function () {
        $e = marketingEditions();
        $rina = referrer();

        $nadia = signUpThrough(route('referrals.link', $rina->referralCode()), 'nadia@gmail.com');

        $referral = Referral::query()->sole();
        expect($referral->referrer_id)->toBe($rina->id)
            ->and($referral->status)->toBe(ReferralStatus::Pending)
            ->and($referral->discountCoupon->user_id)->toBe($nadia->id)
            ->and($referral->discountCoupon->value)->toBe(10);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'referral.welcome' && $m->hasTo('nadia@gmail.com'));

        // Nothing for the referrer yet; a free order does not count either.
        event(new OrderPaid(paidOrderFor($nadia, $e['current'], [submittedEntry($nadia, $e['street'])], 'USD', 0)));
        expect($referral->fresh()->status)->toBe(ReferralStatus::Pending)
            ->and(Coupon::query()->where('user_id', $rina->id)->exists())->toBeFalse();

        event(new OrderPaid(paidOrderFor($nadia, $e['current'], [submittedEntry($nadia, $e['nature'])], 'USD', 2500)));

        $referral->refresh();
        expect($referral->status)->toBe(ReferralStatus::Rewarded)
            ->and($referral->rewardCoupon->user_id)->toBe($rina->id)
            ->and($referral->rewardCoupon->value)->toBe(20);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'referral.rewarded' && $m->hasTo($rina->email));

        // Only the first paid order counts.
        event(new OrderPaid(paidOrderFor($nadia, $e['current'], [submittedEntry($nadia, $e['street'])], 'USD', 2500)));
        expect(Coupon::query()->where('user_id', $rina->id)->count())->toBe(1);

        // The referrer's page shows it.
        $this->actingAs($rina)->get(route('account.referrals'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('User/Referrals')
            ->where('link', route('referrals.link', $rina->referralCode()))
            ->where('stats.paid', 1)
            ->where('referrals.0.name', 'Nadia I.')
            ->where('coupons.0.percent', 20));
    });

    it('does not count referring yourself', function (string $email, string $ip, string $reason) {
        marketingEditions();
        $rina = referrer();

        signUpThrough(route('referrals.link', $rina->referralCode()), $email, $ip);

        $referral = Referral::query()->sole();
        expect($referral->status)->toBe(ReferralStatus::Blocked)
            ->and($referral->blocked_reason)->toBe($reason)
            ->and($referral->discount_coupon_id)->toBeNull();
        Mail::assertNotQueued(TemplateMail::class, fn (TemplateMail $m) => $m->key === 'referral.welcome');
    })->with([
        'same connection as the referrer signed up from' => ['other@gmail.com', '203.0.113.7', 'same_ip'],
        'same private email domain' => ['assistant@studio.example', '198.51.100.30', 'same_domain'],
    ]);

    it('counts friends on public mail providers and from other connections', function () {
        marketingEditions();
        $rina = referrer('rina@gmail.com');

        signUpThrough(route('referrals.link', $rina->referralCode()), 'nadia@gmail.com', '198.51.100.40');

        expect(Referral::query()->sole()->status)->toBe(ReferralStatus::Pending);
    });

    it('also blocks a sign-in from the referrer’s last connection', function () {
        marketingEditions();
        $rina = referrer();
        $rina->forceFill(['last_login_ip_hash' => ipHash('192.0.2.88')])->save();

        signUpThrough(route('referrals.link', $rina->referralCode()), 'nadia@gmail.com', '192.0.2.88');

        expect(Referral::query()->sole()->blocked_reason)->toBe('same_ip');
    });

    it('refuses the reward when the friend pays with the referrer’s card', function () {
        $e = marketingEditions();
        $rina = referrer();
        $card = ['card_no' => '432149XXXXXX0667', 'card_issuer' => 'Test Bank'];
        $own = paidOrderFor($rina, $e['previous'], [submittedEntry($rina, $e['oldStreet'])], 'USD', 1500);
        Payment::query()->where('order_id', $own->id)->update(['raw_response' => json_encode($card)]);

        $nadia = signUpThrough(route('referrals.link', $rina->referralCode()), 'nadia@gmail.com');
        $order = paidOrderFor($nadia, $e['current'], [submittedEntry($nadia, $e['street'])], 'USD', 2500);
        Payment::query()->where('order_id', $order->id)->update(['raw_response' => json_encode(['validation' => $card])]);

        event(new OrderPaid($order->fresh()));

        expect(Referral::query()->sole())->status->toBe(ReferralStatus::Blocked)->blocked_reason->toBe('same_payment')
            ->and(Coupon::query()->where('user_id', $rina->id)->exists())->toBeFalse();
    });

    it('ignores links while the programme is paused, and for signed-in visitors', function () {
        marketingEditions();
        $rina = referrer();
        $settings = app(MarketingSettings::class);
        $settings->referrals_enabled = false;
        $settings->save();

        $this->get(route('referrals.link', $rina->referralCode()))->assertRedirect(route('home'));
        signUpThrough(route('referrals.link', $rina->referralCode()), 'nadia@gmail.com');

        expect(Referral::query()->count())->toBe(0);
    });
});

describe('ambassadors', function () {
    it('gives an ambassador a page, a role and a dashboard of the sign-ups it brought', function () {
        $e = marketingEditions();
        Storage::fake('public');
        $rina = photographer('rina@studio.example', attributes: ['country' => 'BD']);
        $admin = opsStaff(Role::ContestManager);

        $this->actingAs($admin)->post(route('admin.ambassadors.store'), [
            'email' => 'rina@studio.example', 'code' => 'rina-dhaka', 'headline' => 'Shoot the monsoon with me',
            'quote' => 'Every street has a story.', 'discount_percent' => 15, 'is_active' => '1',
            'photo' => UploadedFile::fake()->image('rina.jpg', 800, 1000),
        ])->assertSessionHasNoErrors();

        $ambassador = Ambassador::query()->sole();
        expect($rina->fresh()->hasRole(Role::Ambassador->value))->toBeTrue()
            ->and($ambassador->photo_path)->not->toBeNull();
        Storage::disk('public')->assertExists($ambassador->photo_path);
        auth()->logout();

        $this->get('/a/rina-dhaka')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Public/Ambassador')->where('ambassador.headline', 'Shoot the monsoon with me')->where('ambassador.discount', 15));

        $nadia = signUpThrough('/a/rina-dhaka', 'nadia@gmail.com');
        $referral = Referral::query()->sole();
        expect($referral->ambassador_id)->toBe($ambassador->id)
            ->and($referral->discountCoupon->value)->toBe(15);

        event(new OrderPaid(paidOrderFor($nadia, $e['current'], [submittedEntry($nadia, $e['street']), submittedEntry($nadia, $e['nature'])], 'USD', 5000)));
        expect($referral->fresh()->status)->toBe(ReferralStatus::Paid)
            ->and(Coupon::query()->where('user_id', $rina->id)->exists())->toBeFalse(); // ambassadors are counted, not rewarded

        $this->actingAs($rina)->get(route('account.ambassador'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('User/Ambassador')->where('totals.registrations', 1)->where('totals.paying', 1)->where('totals.paidEntries', 2));
        $this->get('/account')->assertInertia(fn (Assert $page) => $page->where('auth.isAmbassador', true));

        // A paused page is gone; removing the ambassador takes the role away.
        $this->actingAs($admin)->put(route('admin.ambassadors.update', $ambassador), ['code' => 'rina-dhaka', 'is_active' => '0'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/a/rina-dhaka')->assertNotFound();
        $this->actingAs($admin)->delete(route('admin.ambassadors.destroy', $ambassador));
        expect($rina->fresh()->hasRole(Role::Ambassador->value))->toBeFalse()
            ->and($referral->fresh()->ambassador_id)->toBeNull();
    });

    it('only lets existing photographer accounts become ambassadors', function () {
        marketingEditions();
        $admin = opsStaff(Role::ContestManager);

        $this->actingAs($admin)->post(route('admin.ambassadors.store'), ['email' => 'nobody@example.org', 'code' => 'nobody'])->assertSessionHasErrors('email');
        $this->post(route('admin.ambassadors.store'), ['email' => $admin->email, 'code' => 'staff'])->assertSessionHasErrors('email');
        $this->get(route('admin.referrals.index'))->assertOk()->assertSee('Programme');
    });
});

it('offers the account’s own referral code in the cart', function () {
    marketingEditions();
    $nadia = signUpThrough(route('referrals.link', referrer()->referralCode()), 'nadia@gmail.com');

    $this->actingAs($nadia)->get(route('account.cart'))->assertInertia(fn (Assert $page) => $page
        ->where('personalCoupons.0.code', Referral::query()->sole()->discountCoupon->code)
        ->where('personalCoupons.0.percent', 10));
});
