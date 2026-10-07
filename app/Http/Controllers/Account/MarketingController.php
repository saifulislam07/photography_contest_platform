<?php

namespace App\Http\Controllers\Account;

use App\Enums\ReferralStatus;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateShareCards;
use App\Models\Coupon;
use App\Models\Entry;
use App\Models\OrderItem;
use App\Models\Referral;
use App\Models\ShareCard;
use App\Models\User;
use App\Services\Marketing\ShareCards;
use App\Services\Reports\FinanceReport;
use App\Settings\MarketingSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The photographer's marketing pages (Phase 24): invite friends (referral link, rewards),
 * the ambassador dashboard and the share cards of their entries.
 */
class MarketingController extends Controller
{
    public function referrals(Request $request, MarketingSettings $settings): Response
    {
        /** @var User $user */
        $user = $request->user();
        $referrals = Referral::query()->where('referrer_id', $user->id)->whereNull('ambassador_id')->with('referred:id,name')->latest()->get();
        $coupons = Coupon::query()->where('user_id', $user->id)->withCount('redemptions')->latest()->get();

        seo()->title(__('Invite friends'))->noindex();

        return Inertia::render('User/Referrals', [
            'enabled' => $settings->referrals_enabled,
            'link' => route('referrals.link', $user->referralCode()),
            'code' => $user->referralCode(),
            'discount' => $settings->referred_discount_percent,
            'reward' => $settings->referrer_reward_percent,
            'stats' => [
                'signedUp' => $referrals->where('status', '!=', ReferralStatus::Blocked)->count(),
                'paid' => $referrals->where('status', ReferralStatus::Rewarded)->count(),
            ],
            // First name and initial only: the friends are other people's accounts.
            'referrals' => $referrals->take(50)->map(fn (Referral $r) => [
                'name' => $this->shortName($r->referred->name),
                'date' => $r->created_at?->toIso8601ZuluString(),
                'status' => $r->status->value,
                'statusLabel' => __($r->status->label()),
            ])->values(),
            'coupons' => $coupons->map(fn (Coupon $c) => [
                'code' => $c->code,
                'description' => $c->description,
                'percent' => $c->value,
                'until' => $c->ends_at?->toIso8601ZuluString(),
                'used' => $c->redemptions_count > 0,
                'expired' => $c->ends_at !== null && $c->ends_at->isPast(),
            ])->values(),
        ]);
    }

    public function ambassador(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $ambassador = $user->ambassador()->first() ?? abort(404);
        $referrals = Referral::query()->where('ambassador_id', $ambassador->id)->where('status', '!=', ReferralStatus::Blocked->value)->with('edition:id,name,year')->get();
        // Every entry the people who came through the page have paid for.
        $paidEntries = OrderItem::query()->whereHas('order', fn ($q) => $q->whereIn('user_id', $referrals->pluck('referred_id'))
            ->whereIn('status', array_map(fn ($s) => $s->value, FinanceReport::PAID_STATUSES)))->count();

        seo()->title(__('Ambassador'))->noindex();

        return Inertia::render('User/Ambassador', [
            'page' => route('ambassadors.show', $ambassador->code),
            'active' => $ambassador->is_active,
            'discount' => $ambassador->discount_percent,
            'totals' => ['registrations' => $referrals->count(), 'paying' => $referrals->whereNotNull('paid_at')->count(), 'paidEntries' => $paidEntries],
            'editions' => $referrals->groupBy(fn (Referral $r): string => $r->edition->name ?? __('No active edition'))
                ->map(fn ($rows, $name) => ['edition' => $name, 'registrations' => $rows->count(), 'paying' => $rows->whereNotNull('paid_at')->count()])
                ->values(),
            'recent' => $referrals->sortByDesc('created_at')->take(20)->map(fn (Referral $r) => [
                'date' => $r->created_at?->toIso8601ZuluString(),
                'paid' => $r->paid_at !== null,
            ])->values(),
        ]);
    }

    public function shareCards(Request $request, ShareCards $cards): Response
    {
        /** @var User $user */
        $user = $request->user();
        $entries = Entry::query()->where('user_id', $user->id)->with(['edition', 'category', 'result', 'images.upload', 'shareCards'])->latest('submitted_at')->get()
            ->filter(fn (Entry $entry) => $cards->allowed($entry) !== []);

        // Missing cards (new results, a first visit) are drawn on the queue.
        $entries->each(function (Entry $entry) use ($cards) {
            $have = $entry->shareCards->map(fn (ShareCard $c) => $c->type->value.$c->format)->all();
            $want = collect($cards->allowed($entry))->flatMap(fn ($type) => array_map(fn ($f) => $type->value.$f, array_keys(ShareCard::FORMATS)))->all();

            if (array_diff($want, $have) !== []) {
                GenerateShareCards::dispatch($entry);
            }
        });

        seo()->title(__('Share cards'))->noindex();

        return Inertia::render('User/ShareCards', [
            'entries' => $entries->map(function (Entry $entry) use ($cards) {
                $allowed = $cards->allowed($entry);

                return [
                    'code' => $entry->code,
                    'title' => $entry->title ?: ($entry->images->first()->title ?? __('Untitled')),
                    'edition' => $entry->edition->name,
                    'category' => (string) $entry->category->name,
                    'shareUrl' => url('/').'?utm_source=share-card&utm_medium=social&utm_campaign='.$entry->edition->year,
                    'cards' => $entry->shareCards->filter(fn (ShareCard $c) => in_array($c->type, $allowed, true))
                        ->sortBy(fn (ShareCard $c) => [$c->type->isResult() ? 0 : 1, $c->format])
                        ->map(fn (ShareCard $c) => [
                            'id' => $c->id,
                            'type' => $c->type->value,
                            'format' => $c->format,
                            'url' => $c->url(),
                            'download' => route('account.share-cards.download', $c),
                        ])->values(),
                    'pending' => count($allowed) * count(ShareCard::FORMATS) > $entry->shareCards->whereIn('type', $allowed)->count(),
                ];
            })->values(),
        ]);
    }

    public function download(Request $request, ShareCard $card, ShareCards $cards): StreamedResponse
    {
        $entry = $card->entry;
        abort_unless($entry->user_id === $request->user()?->id && in_array($card->type, $cards->allowed($entry), true), 404);
        abort_unless(Storage::disk('public')->exists($card->path), 404);

        return Storage::disk('public')->download($card->path, "{$entry->code}-{$card->type->value}-{$card->format}.jpg");
    }

    private function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return trim(($parts[0] ?? '').(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : ''));
    }
}
