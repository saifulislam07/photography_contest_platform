<?php

use App\Enums\Role;
use App\Enums\TermsType;
use App\Models\Page;
use App\Models\TermsAcceptance;
use App\Models\TermsVersion;
use App\Models\User;
use App\Services\TermsService;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

function publishedVersion(TermsType $type, string $version, bool $reaccept = false, string $publishedAgo = '1 day'): TermsVersion
{
    return TermsVersion::factory()->type($type)->create([
        'version' => $version,
        'requires_reacceptance' => $reaccept,
        'published_at' => now()->sub($publishedAgo),
        'summary' => ['en' => "Changes in {$version}"],
    ]);
}

function userWhoAccepted(TermsVersion ...$versions): User
{
    $user = User::factory()->create();
    app(TermsService::class)->accept($user, $versions);

    return $user;
}

it('records acceptance of every current version at registration', function () {
    $terms = publishedVersion(TermsType::Terms, '1.0');
    $privacy = publishedVersion(TermsType::Privacy, '1.0');
    TermsVersion::factory()->draft()->create(['version' => '2.0']);

    $this->withHeader('User-Agent', 'PestBrowser/1.0')->post(route('register.store'), [
        'name' => 'New User', 'email' => 'new@example.com', 'country' => 'BD',
        'password' => 'secret-password', 'password_confirmation' => 'secret-password', 'terms' => true,
    ])->assertSessionHasNoErrors();

    $acceptances = TermsAcceptance::with('termsVersion')->get();

    expect($acceptances->pluck('terms_version_id')->sort()->values()->all())->toBe([$terms->id, $privacy->id])
        ->and($acceptances->first()->ip)->toBe('127.0.0.1')
        ->and($acceptances->first()->user_agent)->toBe('PestBrowser/1.0');
});

it('lets users in when they accepted the current versions', function () {
    $terms = publishedVersion(TermsType::Terms, '1.0');

    $this->actingAs(userWhoAccepted($terms))->get(route('account.dashboard'))->assertOk();
});

it('forces re-acceptance of a new version that requires it', function () {
    $v1 = publishedVersion(TermsType::Terms, '1.0', publishedAgo: '1 month');
    $user = userWhoAccepted($v1);
    $v2 = publishedVersion(TermsType::Terms, '2.0', reaccept: true);

    $this->actingAs($user)->get(route('account.profile'))->assertRedirect(route('account.terms'));

    $this->actingAs($user)->get(route('account.terms'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/AcceptTerms')
            ->has('versions', 1)
            ->where('versions.0.version', '2.0')
            ->where('versions.0.summary', 'Changes in 2.0'));

    $this->actingAs($user)->post(route('account.terms.accept'), ['accept' => false])->assertSessionHasErrors('accept');

    $this->actingAs($user)->post(route('account.terms.accept'), ['accept' => true])
        ->assertRedirect(route('account.profile')); // back to where they were going

    expect(TermsAcceptance::where('user_id', $user->id)->where('terms_version_id', $v2->id)->exists())->toBeTrue();
    $this->actingAs($user)->get(route('account.profile'))->assertOk();
});

it('does not force minor versions on users who accepted an earlier one', function () {
    $v1 = publishedVersion(TermsType::Terms, '1.0', publishedAgo: '1 month');
    $user = userWhoAccepted($v1);
    publishedVersion(TermsType::Terms, '1.1', reaccept: false);

    $this->actingAs($user)->get(route('account.dashboard'))->assertOk();
});

it('still forces a skipped major version when a later minor one is current', function () {
    $v1 = publishedVersion(TermsType::Terms, '1.0', publishedAgo: '3 months');
    $user = userWhoAccepted($v1);
    publishedVersion(TermsType::Terms, '2.0', reaccept: true, publishedAgo: '2 months');
    $v21 = publishedVersion(TermsType::Terms, '2.1', reaccept: false, publishedAgo: '1 month');

    expect(app(TermsService::class)->pendingFor($user)->pluck('id')->all())->toBe([$v21->id]);
});

it('ignores unpublished and scheduled versions', function () {
    $v1 = publishedVersion(TermsType::Terms, '1.0');
    $user = userWhoAccepted($v1);
    TermsVersion::factory()->draft()->requiringReacceptance()->create(['version' => '2.0']);
    TermsVersion::factory()->requiringReacceptance()->create(['version' => '3.0', 'published_at' => now()->addWeek()]);

    $this->actingAs($user)->get(route('account.dashboard'))->assertOk();
});

it('makes Google sign-ups accept the terms before using the panel', function () {
    publishedVersion(TermsType::Terms, '1.0');
    $google = (new GoogleUser)->map(['id' => 'g-1', 'name' => 'G User', 'email' => 'g@example.com']);
    $google->setRaw(['email_verified' => true]);
    Socialite::shouldReceive('driver->user')->andReturn($google);

    $this->get(route('auth.google.callback'));

    $this->get(route('account.dashboard'))->assertRedirect(route('account.terms'));
});

it('protects the rest of the site only in the user panel', function () {
    publishedVersion(TermsType::Terms, '1.0');
    $user = User::factory()->create(); // accepted nothing

    $this->actingAs($user)->get('/')->assertOk();
});

describe('public pages', function () {
    it('shows the latest published version with its date and history', function () {
        publishedVersion(TermsType::Privacy, '1.0', publishedAgo: '2 months');
        publishedVersion(TermsType::Privacy, '2.0', publishedAgo: '1 day');
        TermsVersion::factory()->type(TermsType::Privacy)->draft()->create(['version' => '3.0-draft']);

        $this->get(route('legal.show', 'privacy'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Legal')
                ->where('title', 'Privacy Policy')
                ->where('version', '2.0')
                ->where('isCurrent', true)
                ->has('history', 2)
                ->where('history.0.version', '2.0')
                ->where('history.1.version', '1.0'));
    });

    it('shows an older version, marked as old and noindex', function () {
        app()->detectEnvironment(fn () => 'production');
        publishedVersion(TermsType::Terms, '1.0', publishedAgo: '2 months');
        publishedVersion(TermsType::Terms, '2.0');

        $this->get(route('legal.version', ['terms', '1.0']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('version', '1.0')->where('isCurrent', false)->where('seo.robots', 'noindex, nofollow'));
    });

    it('never shows drafts', function () {
        TermsVersion::factory()->draft()->create(['version' => '9.9']);

        $this->get(route('legal.version', ['terms', '9.9']))->assertNotFound();
    });

    it('falls back to the CMS page until a version is published', function () {
        Page::factory()->create(['slug' => 'terms', 'title' => ['en' => 'Terms (CMS)'], 'body' => ['en' => '<p>Draft terms</p>']]);

        $this->get(route('legal.show', 'terms'))->assertInertia(fn (Assert $page) => $page
            ->where('title', 'Terms (CMS)')
            ->where('version', null)
            ->where('body', '<p>Draft terms</p>'));
    });

    it('404s when there is neither a version nor a page', function () {
        $this->get(route('legal.show', 'rules'))->assertNotFound();
    });
});

describe('admin', function () {
    beforeEach(function () {
        $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
    });

    it('creates a draft, prefilled from the current text, then publishes it', function () {
        publishedVersion(TermsType::Terms, '1.0');

        $this->actingAs($this->manager)->get(route('admin.terms.create', ['type' => 'terms']))->assertOk();

        $this->actingAs($this->manager)->post(route('admin.terms.store'), [
            'type' => 'terms', 'version' => '2.0',
            'body' => ['en' => '<div>New terms</div><script>x</script>'],
            'summary' => ['en' => 'We changed the refund window.'],
            'requires_reacceptance' => '1',
        ])->assertSessionHasNoErrors();

        $draft = TermsVersion::where('version', '2.0')->sole();
        expect($draft->published_at)->toBeNull()->and($draft->body)->toBe('<div>New terms</div>');

        $this->actingAs($this->manager)->post(route('admin.terms.publish', $draft))->assertRedirect();

        expect($draft->fresh()->isPublished())->toBeTrue()
            ->and(app(TermsService::class)->currentFor(TermsType::Terms)?->id)->toBe($draft->id);
    });

    it('never changes or deletes a published version', function () {
        $published = publishedVersion(TermsType::Terms, '1.0');

        $this->actingAs($this->manager)->put(route('admin.terms.update', $published), [
            'type' => 'terms', 'version' => '1.0', 'body' => ['en' => '<p>Sneaky edit</p>'],
        ])->assertForbidden();

        $this->actingAs($this->manager)->delete(route('admin.terms.destroy', $published))->assertForbidden();

        expect(fn () => $published->update(['body' => ['en' => 'x']]))->toThrow(LogicException::class);
    });

    it('rejects duplicate version numbers of the same type', function () {
        publishedVersion(TermsType::Terms, '1.0');

        $this->actingAs($this->manager)->post(route('admin.terms.store'), [
            'type' => 'terms', 'version' => '1.0', 'body' => ['en' => '<p>x</p>'],
        ])->assertSessionHasErrors('version');
    });
});
