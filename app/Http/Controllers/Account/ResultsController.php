<?php

namespace App\Http\Controllers\Account;

use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Http\Controllers\Controller;
use App\Models\Award;
use App\Models\Certificate;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\User;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The entrant's results per edition. Until an edition's results are published
 * nothing about stages, awards or scores is sent — only that results are coming.
 */
class ResultsController extends Controller
{
    public function __invoke(Request $request, PrivateMediaUrls $media): Response
    {
        /** @var User $user */
        $user = $request->user();

        $entries = Entry::query()->where('user_id', $user->id)
            ->whereIn('status', [EntryStatus::Submitted, EntryStatus::Rejected, EntryStatus::Disqualified])
            ->with(['edition.phaseWindows', 'category', 'images' => fn ($q) => $q->with('upload')->limit(1)])
            ->orderByDesc('edition_id')->orderBy('id')->get();

        $published = $entries->filter(fn (Entry $entry) => $entry->edition->resultsArePublished())->pluck('id');
        $entries->filter(fn (Entry $entry) => $published->contains($entry->id))
            ->load(['result', 'awards.prize.sponsor.media', 'awards.payout', 'certificates' => fn ($q) => $q->whereNull('revoked_at')]);

        seo()->title(__('Results'))->noindex();

        return Inertia::render('User/Results', [
            'editions' => $entries->groupBy('edition_id')->map(function ($group) use ($user, $media) {
                /** @var Edition $edition */
                $edition = $group->first()->edition;
                $isPublished = $edition->resultsArePublished();

                return [
                    'name' => $edition->name,
                    'published' => $isPublished,
                    'publishedAt' => $edition->results_published_at?->toIso8601ZuluString(),
                    'expectedAt' => $isPublished ? null : $this->expectedAt($edition),
                    'timezone' => $edition->timezone,
                    'entries' => $group->map(fn (Entry $entry) => [
                        'id' => $entry->id,
                        'code' => $entry->code,
                        'title' => $entry->title,
                        'category' => (string) $entry->category->name,
                        'thumb' => ($upload = $entry->images->first()?->upload) ? $media->url($user, $upload, 'thumb') : null,
                        ...($isPublished ? $this->result($entry, $edition) : ['result' => null]),
                    ])->values(),
                ];
            })->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Entry $entry, Edition $edition): array
    {
        $result = $entry->result;
        $certificate = $entry->certificates->first();

        return [
            'result' => $result === null ? ($entry->status === EntryStatus::Submitted ? null : ['stage' => 'not_eligible', 'label' => __('Not eligible')]) : [
                'stage' => $result->stage->value,
                'label' => __($result->stage->label()),
                'rank' => $result->rank,
                'score' => $edition->settings->showScoresInResults && $result->score !== null ? round((float) $result->score, 2) : null,
            ],
            'awards' => $entry->awards->map(fn (Award $award) => [
                'title' => $award->title(),
                'citation' => $award->citation,
                'sponsor' => $award->prize->sponsor ? [
                    'name' => $award->prize->sponsor->name,
                    'logo' => $award->prize->sponsor->logoUrl(),
                    'url' => route('sponsors.go', [$award->prize->sponsor, 'results_page']),
                ] : null,
                'payout' => $award->payout && $award->payout->user_id === $entry->user_id ? [
                    'url' => route('account.payouts.show', $award->payout),
                    'status' => $award->payout->status->value,
                    'statusLabel' => __($award->payout->status->label()),
                    'amount' => $award->payout->money()->format(),
                ] : null,
            ])->values(),
            'certificate' => $certificate instanceof Certificate ? [
                'download' => route('account.certificates.download', $certificate),
                'verify' => $certificate->verifyUrl(),
            ] : null,
        ];
    }

    /**
     * When results are expected: the scheduled moment, else the results phase start.
     */
    private function expectedAt(Edition $edition): ?string
    {
        $at = $edition->results_publish_at
            ?? $edition->phaseWindows->first(fn ($window) => $window->phase === EditionPhase::Results)?->starts_at;

        return $at?->isFuture() ? $at->toIso8601ZuluString() : null;
    }
}
