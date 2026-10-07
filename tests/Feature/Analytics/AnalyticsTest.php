<?php

require_once __DIR__.'/AnalyticsSupport.php';

use App\Enums\Role;
use App\Models\DailyEditionStat;
use App\Models\EditionSponsor;
use App\Models\EditionStat;
use App\Models\Sponsor;
use App\Models\User;
use App\Models\UserAttribution;
use App\Services\Analytics\AnalyticsReport;
use App\Services\Analytics\Attribution;
use App\Services\Analytics\StatsBuilder;
use App\Services\Analytics\VisitorCounter;
use App\Services\Privacy\DataExportBuilder;
use App\Services\Sponsors\SponsorReport;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Phase 23: aggregate tables, the analytics dashboard, attribution and visitors.
 */

afterEach(fn () => Carbon::setTestNow());

function analyticsReport(): AnalyticsReport
{
    return app(AnalyticsReport::class);
}

describe('aggregates', function () {
    it('adds up the season per day, currency and dimension', function () {
        $s = analyticsSeason();
        $this->artisan('stats:build', ['--full' => true])->assertSuccessful();

        $totals = analyticsReport()->totals($s['edition']);
        expect($totals['registrations'])->toBe(4) // alice, bob, carol, dave — not erin (2024), not staff
            ->and($totals['entries_created'])->toBe(5)
            ->and($totals['entries_paid'])->toBe(4)
            ->and($totals['orders'])->toBe(3)
            ->and($totals['currencies'])->toBe([
                ['currency' => 'BDT', 'orders' => 1, 'entries_paid' => 1, 'revenue' => 150000, 'discount' => 0, 'refunds' => 0, 'refunded' => 0, 'net' => 150000],
                ['currency' => 'USD', 'orders' => 2, 'entries_paid' => 3, 'revenue' => 4500, 'discount' => 500, 'refunds' => 1, 'refunded' => 500, 'net' => 4000],
            ]);

        // Days are the edition's local days: 30 Mar 20:00 UTC is 31 Mar in Dhaka.
        expect(DailyEditionStat::query()->where('dimension', 'total')->where('currency', 'BDT')->sole()->date->toDateString())->toBe('2026-03-31');

        $countries = collect(analyticsReport()->countries($s['edition']))->keyBy('country');
        expect($countries['BD'])->toMatchArray(['name' => 'Bangladesh', 'registrations' => 2, 'entries_created' => 3, 'entries_paid' => 2, 'revenue' => ['USD' => 3000]])
            ->and($countries['US'])->toMatchArray(['registrations' => 1, 'entries_paid' => 1, 'revenue' => ['BDT' => 150000]])
            ->and($countries['GB'])->toMatchArray(['registrations' => 0, 'entries_paid' => 1])
            ->and($countries['IN'])->toMatchArray(['registrations' => 1, 'entries_paid' => 0]);

        expect(analyticsReport()->coupons($s['edition']))->toBe([
            ['coupon' => 'EARLY', 'currency' => 'USD', 'uses' => 1, 'entries_paid' => 2, 'discount' => 500, 'revenue' => 3000],
        ]);

        expect(analyticsReport()->gateways($s['edition']))->toBe([
            ['gateway' => 'sslcommerz', 'label' => 'SSLCommerz', 'currency' => 'BDT', 'orders' => 1, 'revenue' => 150000],
            ['gateway' => 'stripe', 'label' => 'Stripe', 'currency' => 'USD', 'orders' => 2, 'revenue' => 4500],
        ]);

        $categories = collect(analyticsReport()->categories($s['edition']))->keyBy('category');
        expect($categories['Street'])->toBe(['category' => 'Street', 'entries_created' => 3, 'entries_paid' => 2, 'fees' => ['USD' => 3500]])
            ->and($categories['Nature'])->toBe(['category' => 'Nature', 'entries_created' => 2, 'entries_paid' => 2, 'fees' => ['BDT' => 150000, 'USD' => 1500]]);

        $sources = collect(analyticsReport()->attribution($s['edition'], 'source'))->keyBy('value');
        expect($sources['facebook'])->toMatchArray(['registrations' => 1, 'orders' => 1, 'revenue' => ['USD' => 3000]])
            ->and($sources[StatsBuilder::UNKNOWN_SOURCE])->toMatchArray(['registrations' => 3, 'orders' => 2])
            ->and(collect(analyticsReport()->attribution($s['edition'], 'campaign'))->pluck('value')->all())->toContain('spring', StatsBuilder::NO_CAMPAIGN);
    });

    it('keeps the funnel, paying and returning entrants in the edition snapshot', function () {
        $s = analyticsSeason();
        app(StatsBuilder::class)->build($s['edition']);

        $stat = EditionStat::query()->where('edition_id', $s['edition']->id)->sole();

        expect($stat->deadline_on->toDateString())->toBe('2026-04-01')
            ->and($stat->season_starts_on->toDateString())->toBe('2026-01-01')
            ->and([$stat->funnel_registered, $stat->funnel_verified, $stat->funnel_drafted, $stat->funnel_carted, $stat->funnel_paid])->toBe([4, 3, 3, 3, 2])
            ->and($stat->paying_users)->toBe(3)
            ->and($stat->returning_users)->toBe(1)
            ->and($stat->entries_paid)->toBe(4)
            ->and($stat->entries_submitted)->toBe(4)
            ->and($stat->countries)->toBe(3)
            ->and($stat->averageEntriesPerPayingUser())->toBe(1.33)
            ->and($stat->returningRate())->toBe(33.3);

        expect(analyticsReport()->funnel($stat)[4])->toBe(['step' => 'Paid', 'users' => 2, 'of_previous' => 66.7, 'of_registered' => 50.0]);
    });

    it('aligns cumulative paid entries on the days before each deadline', function () {
        $s = analyticsSeason();
        app(StatsBuilder::class)->build($s['previous']);
        app(StatsBuilder::class)->build($s['edition']);

        $series = collect(analyticsReport()->cumulative($s['edition']))->keyBy('year');

        expect($series[2026]['current'])->toBeTrue()
            ->and($series[2026]['points'])->toBe([['x' => -59, 'y' => 2], ['x' => -31, 'y' => 3], ['x' => -1, 'y' => 4]])
            ->and($series[2025]['points'])->toBe([['x' => -59, 'y' => 1]]);
    });

    it('rebuilds recent days without touching earlier ones, as often as it runs', function () {
        $s = analyticsSeason();
        app(StatsBuilder::class)->build($s['edition']);
        $before = analyticsReport()->totals($s['edition']);
        $rows = DailyEditionStat::query()->count();

        app(StatsBuilder::class)->build($s['edition'], '2026-03-30');
        app(StatsBuilder::class)->build($s['edition'], '2026-03-30');

        expect(analyticsReport()->totals($s['edition']))->toBe($before)
            ->and(DailyEditionStat::query()->count())->toBe($rows);
    });
});

describe('the dashboard', function () {
    it('shows every section from the aggregates, never from the raw tables', function () {
        $s = analyticsSeason();
        app(StatsBuilder::class)->build($s['previous']);
        app(StatsBuilder::class)->build($s['edition']);
        $finance = opsStaff(Role::Finance);

        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        $this->actingAs($finance)->get(route('admin.analytics.index', ['edition' => $s['edition']->id]))->assertOk()
            ->assertSee('Paid entries over time')->assertSee('Registration funnel')->assertSee('Entries by country')
            ->assertSee('Bangladesh')->assertSee('EARLY')->assertSee('facebook')->assertSee('Street')
            ->assertSee('33.3 %')->assertSee('1.33')
            ->assertSee('aria-label="Map of paid entries by country"', false);

        $raw = collect($queries)->filter(fn (string $sql) => preg_match('/\b(from|join) `(entries|orders|order_items|payments|refunds|carts|cart_items|user_attributions)`/i', $sql) === 1);
        expect($raw->all())->toBe([]);
    });

    it('exports any section as CSV for staff who may export reports', function () {
        $s = analyticsSeason();
        app(StatsBuilder::class)->build($s['edition']);

        $csv = $this->actingAs(opsStaff(Role::Finance))->get(route('admin.analytics.csv', [$s['edition'], 'countries']))->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();

        expect($csv)->toContain('country,name,registrations,entries_created,entries_paid,currency,amount')
            ->toContain('BD,Bangladesh,2,3,2,USD,30')
            ->toContain('US,"United States",1,1,1,BDT,1500');

        foreach (AnalyticsReport::SECTIONS as $section) {
            $this->get(route('admin.analytics.csv', [$s['edition'], $section]))->assertOk();
        }
        $this->get(route('admin.analytics.csv', [$s['edition'], 'nothing']))->assertNotFound();

        // Contest managers see the dashboard but may not export.
        $manager = opsStaff(Role::ContestManager);
        $this->actingAs($manager)->get(route('admin.analytics.index'))->assertOk();
        $this->get(route('admin.analytics.csv', [$s['edition'], 'countries']))->assertForbidden();
        $this->actingAs(opsStaff(Role::Support))->get(route('admin.analytics.index'))->assertForbidden();
    });

    it('rebuilds an edition on demand', function () {
        $s = analyticsSeason();

        $this->actingAs(opsStaff(Role::Finance))->post(route('admin.analytics.refresh', $s['edition']))->assertSessionHasNoErrors();

        expect(EditionStat::query()->where('edition_id', $s['edition']->id)->exists())->toBeTrue();
    });

    it('stays under a second with 50,000 entries', function () {
        $s = analyticsSeason();
        $edition = $s['edition'];
        $now = now()->toDateTimeString();
        $template = collect($s['alice']->entries()->first()->getAttributes())->except(['id', 'code', 'user_id', 'created_at', 'updated_at', 'submitted_at'])->all();
        $countries = ['BD', 'IN', 'US', 'GB', 'DE', 'FR', 'BR', 'JP', 'NG', 'ZA', 'AU', 'CA'];

        foreach (array_chunk(range(1, 5000), 1000) as $chunk) {
            DB::table('users')->insert(array_map(fn (int $i) => [
                'name' => "Load {$i}", 'email' => "load{$i}@example.test", 'password' => 'x', 'country' => $countries[$i % 12],
                'created_at' => Carbon::parse('2026-01-01')->addMinutes($i * 25), 'updated_at' => $now, 'email_verified_at' => $now,
            ], $chunk));
        }
        $users = DB::table('users')->where('email', 'like', 'load%')->pluck('id')->all();

        foreach (array_chunk(range(1, 50000), 2000) as $chunk) {
            DB::table('entries')->insert(array_map(fn (int $i) => [...$template, 'code' => 'L'.Str::padLeft((string) $i, 7, '0'),
                'user_id' => $users[$i % 5000], 'category_id' => $i % 2 ? $s['street']->id : $s['nature']->id,
                'created_at' => Carbon::parse('2026-01-15')->addMinutes($i), 'updated_at' => $now], $chunk));
        }

        foreach (array_chunk(range(0, 4999), 1000) as $chunk) {
            DB::table('orders')->insert(array_map(fn (int $i) => ['number' => 'LT'.$i, 'user_id' => $users[$i], 'edition_id' => $edition->id,
                'currency' => $i % 3 ? 'USD' : 'BDT', 'subtotal' => 2000, 'discount' => 0, 'total' => 2000, 'status' => 'paid', 'price_snapshot' => '[]',
                'paid_at' => Carbon::parse('2026-01-20')->addMinutes($i * 20), 'created_at' => $now, 'updated_at' => $now], $chunk));
        }
        $orders = DB::table('orders')->where('number', 'like', 'LT%')->pluck('id', 'user_id');
        $items = DB::table('entries')->where('code', 'like', 'L%')->get(['id', 'user_id'])
            ->map(fn ($e) => ['order_id' => $orders[$e->user_id], 'entry_id' => $e->id, 'amount' => 400, 'created_at' => $now, 'updated_at' => $now]);
        foreach ($items->chunk(2000) as $chunk) {
            DB::table('order_items')->insert($chunk->values()->all());
        }

        expect(DB::table('entries')->where('edition_id', $edition->id)->count())->toBeGreaterThanOrEqual(50000);

        app(StatsBuilder::class)->build($edition);
        $this->actingAs($finance = opsStaff(Role::Finance))->get(route('admin.analytics.index', ['edition' => $edition->id]))->assertOk(); // compiled views warm

        $started = hrtime(true);
        $this->get(route('admin.analytics.index', ['edition' => $edition->id]))->assertOk()->assertSee('50,004');
        $ms = (hrtime(true) - $started) / 1e6;

        expect($ms)->toBeLessThan(1000.0);
    });
});

describe('visitors and attribution', function () {
    it('counts each visitor once a day, never crawlers or staff pages', function () {
        $s = analyticsSeason();
        Carbon::setTestNow('2026-02-15 10:00:00');

        $this->get('/')->assertOk();
        // The same browser again (it sends its session cookie back).
        $this->withCookie(config('session.cookie'), app('session.store')->getId())->get('/faq')->assertOk();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get('/');
        $this->actingAs(opsStaff(Role::SuperAdmin))->get('/admin');

        $other = Request::create('/');
        $other->headers->set('User-Agent', 'Mozilla/5.0');
        $other->setLaravelSession(tap(new Store('other', new ArraySessionHandler(60)))->setId(Str::random(40)));
        app(VisitorCounter::class)->record($other);

        expect(app(VisitorCounter::class)->count('2026-02-15'))->toBe(2);

        $this->artisan('stats:build', ['--edition' => [$s['edition']->id], '--days' => 3])->assertSuccessful();
        expect(DB::table('daily_visitors')->where('date', '2026-02-15')->value('visitors'))->toBe(2)
            ->and(EditionStat::query()->where('edition_id', $s['edition']->id)->value('visitors'))->toBe(2)
            ->and(analyticsReport()->totals($s['edition'])['visitors'])->toBe(2);
    });

    it('keeps the first visit and attaches it at registration when analytics cookies are accepted', function () {
        $this->get('/?utm_source=Newsletter&utm_medium=email&utm_campaign=spring27')->assertOk()->assertCookieMissing(Attribution::COOKIE);
        $this->withHeader('Referer', 'https://www.google.com/search?q=photo+contest')->get('/categories'); // later visits do not replace it

        $this->withUnencryptedCookie('cookie_consent', 'v1.necessary.analytics')->get('/faq')->assertCookie(Attribution::COOKIE);

        $this->withUnencryptedCookie('cookie_consent', 'v1.necessary.analytics')->post(route('register.store'), [
            'name' => 'Nadia Islam', 'email' => 'nadia@example.org', 'country' => 'BD',
            'password' => 'secret-password', 'password_confirmation' => 'secret-password', 'terms' => true,
        ])->assertSessionHasNoErrors();

        $attribution = User::query()->where('email', 'nadia@example.org')->sole()->attribution;
        expect($attribution)->not->toBeNull()
            ->and($attribution->only(['source', 'medium', 'campaign', 'landing_path']))->toBe(['source' => 'newsletter', 'medium' => 'email', 'campaign' => 'spring27', 'landing_path' => '/']);

        // The account's own data export shows it.
        expect(app(DataExportBuilder::class)->profile($attribution->user)['first_visit'])->toMatchArray(['source' => 'newsletter', 'campaign' => 'spring27']);
    });

    it('attributes nothing without analytics consent', function () {
        $this->get('/?utm_source=newsletter&utm_campaign=spring27');
        $this->withUnencryptedCookie('cookie_consent', 'v1.necessary')->get('/faq')->assertCookieMissing(Attribution::COOKIE);

        $this->withUnencryptedCookie('cookie_consent', 'v1.necessary')->post(route('register.store'), [
            'name' => 'Omar Faruk', 'email' => 'omar@example.org', 'country' => 'BD',
            'password' => 'secret-password', 'password_confirmation' => 'secret-password', 'terms' => true,
        ])->assertSessionHasNoErrors();

        expect(UserAttribution::query()->count())->toBe(0)
            ->and(session(Attribution::SESSION_KEY))->toBeNull();
    });

    it('names the source of a visit from its referrer', function (?string $referrer, string $query, array $expected) {
        $request = Request::create('/landing'.$query, server: array_filter(['HTTP_REFERER' => $referrer, 'HTTP_HOST' => 'awards.test']));

        expect(app(Attribution::class)->fromRequest($request))->toMatchArray($expected);
    })->with([
        'google search' => ['https://www.google.co.uk/search?q=x', '', ['source' => 'google', 'medium' => 'organic', 'referrer' => 'google.co.uk']],
        'facebook link' => ['https://l.facebook.com/l.php?u=x', '', ['source' => 'facebook', 'medium' => 'social']],
        'another site' => ['https://blog.photographers.example/post', '', ['source' => 'blog.photographers.example', 'medium' => 'referral']],
        'our own site' => ['https://awards.test/prizes', '', ['source' => 'direct', 'medium' => '(none)', 'referrer' => null]],
        'typed in' => [null, '', ['source' => 'direct', 'medium' => '(none)']],
        'utm wins' => ['https://www.google.com/', '?utm_source=Instagram&utm_medium=Story&utm_campaign=Finalists', ['source' => 'instagram', 'medium' => 'story', 'campaign' => 'Finalists']],
    ]);
});

it('gives sponsors the edition at a glance in their report', function () {
    $s = analyticsSeason();
    DB::table('daily_visitors')->insert([['date' => '2026-02-01', 'visitors' => 120], ['date' => '2026-02-02', 'visitors' => 80], ['date' => '2025-06-01', 'visitors' => 999]]);
    app(StatsBuilder::class)->build($s['edition']);

    $sponsor = Sponsor::factory()->create();
    EditionSponsor::query()->forceCreate(['edition_id' => $s['edition']->id, 'sponsor_id' => $sponsor->id, 'placements' => []]);

    expect(app(SponsorReport::class)->build($sponsor, $s['edition'])['context'])->toBe(['visitors' => 200, 'entries' => 4, 'countries' => 3]);

    $this->actingAs(opsStaff(Role::SuperAdmin))->get(route('admin.sponsors.report', [$sponsor, 'edition' => $s['edition']->id]))
        ->assertOk()->assertSee('200 visitors');
    $this->get(route('admin.sponsors.report.pdf', [$sponsor, $s['edition']]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});
