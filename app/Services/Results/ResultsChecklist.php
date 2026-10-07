<?php

namespace App\Services\Results;

use App\Enums\AppealStatus;
use App\Enums\CertificateType;
use App\Enums\RoundStatus;
use App\Models\Appeal;
use App\Models\Award;
use App\Models\CertificateTemplate;
use App\Models\Edition;
use App\Models\JudgingRound;
use App\Models\Prize;
use App\Models\PublicVotingRound;
use App\Models\VerificationRequest;

/**
 * What must be true before an edition's results can be published. Blocking
 * items stop PublishResults; the others are reminders.
 */
class ResultsChecklist
{
    /**
     * @return list<array{key: string, label: string, ok: bool, blocking: bool, detail: string, url: string|null}>
     */
    public function check(Edition $edition): array
    {
        $rounds = JudgingRound::query()->where('edition_id', $edition->id)->get();
        $unfinished = $rounds->where('status', '!=', RoundStatus::Finalized);

        $openVerifications = VerificationRequest::query()->open()
            ->whereHas('entry', fn ($q) => $q->where('edition_id', $edition->id))->count();

        $pendingAppeals = Appeal::query()->where('status', AppealStatus::Pending)
            ->whereHas('entry', fn ($q) => $q->where('edition_id', $edition->id))->count();

        // People's Choice prizes are decided by the public vote, often after publishing (Phase 22).
        $publicVote = PublicVotingRound::query()->where('edition_id', $edition->id)->whereNotNull('prize_id')->pluck('prize_id');
        $prizes = Prize::query()->where('edition_id', $edition->id)->whereNotIn('id', $publicVote)->get();
        $awards = Award::query()->where('edition_id', $edition->id)->whereNotIn('prize_id', $publicVote)->get();
        $unassigned = $prizes->whereNotIn('id', $awards->pluck('prize_id'));
        $publicUnassigned = $publicVote->diff(Award::query()->whereIn('prize_id', $publicVote)->pluck('prize_id'));
        $locale = (string) array_key_first(config('contest.locales'));
        $noCitation = $awards->filter(fn (Award $award) => blank($award->getTranslation('citation', $locale, false)));

        $types = CertificateType::cases();
        if (! $edition->settings->participationCertificates) {
            $types = array_values(array_filter($types, fn (CertificateType $t) => $t !== CertificateType::Participation));
        }
        $designed = CertificateTemplate::query()->where('edition_id', $edition->id)->pluck('type')->map(fn ($t) => $t instanceof CertificateType ? $t->value : $t)->all();
        $undesigned = array_filter($types, fn (CertificateType $t) => ! in_array($t->value, $designed, true));

        $items = [
            [
                'key' => 'rounds',
                'label' => 'All judging rounds are finalized',
                'ok' => $rounds->isNotEmpty() && $unfinished->isEmpty(),
                'blocking' => true,
                'detail' => $rounds->isEmpty() ? 'No judging rounds yet.' : ($unfinished->isEmpty() ? "{$rounds->count()} rounds finalized." : 'Still running: '.$unfinished->pluck('name')->implode(', ').'.'),
                'url' => route('admin.editions.rounds.index', $edition),
            ],
            [
                'key' => 'verifications',
                'label' => 'Every verification request is decided',
                'ok' => $openVerifications === 0,
                'blocking' => true,
                'detail' => $openVerifications === 0 ? 'Nothing waiting.' : "{$openVerifications} still open.",
                'url' => route('admin.verification.index'),
            ],
            [
                'key' => 'appeals',
                'label' => 'Every appeal is decided',
                'ok' => $pendingAppeals === 0,
                'blocking' => true,
                'detail' => $pendingAppeals === 0 ? 'Nothing waiting.' : "{$pendingAppeals} pending.",
                'url' => route('admin.appeals.index', ['status' => 'pending']),
            ],
            [
                'key' => 'prizes',
                'label' => 'Every prize is assigned',
                'ok' => $prizes->isNotEmpty() && $unassigned->isEmpty(),
                'blocking' => true,
                'detail' => $prizes->isEmpty() ? 'This edition has no prizes.' : ($unassigned->isEmpty() ? "{$prizes->count()} prizes assigned." : "{$unassigned->count()} of {$prizes->count()} still open."),
                'url' => route('admin.editions.results.awards', $edition),
            ],
            [
                'key' => 'citations',
                'label' => 'Every award has a jury citation',
                'ok' => $awards->isNotEmpty() && $noCitation->isEmpty(),
                'blocking' => true,
                'detail' => $noCitation->isEmpty() ? ($awards->isEmpty() ? 'No awards yet.' : 'All written.') : "{$noCitation->count()} missing.",
                'url' => route('admin.editions.results.awards', $edition),
            ],
            [
                'key' => 'peoples_choice',
                'label' => "People's Choice prizes are given",
                'ok' => $publicUnassigned->isEmpty(),
                'blocking' => false,
                'detail' => $publicUnassigned->isEmpty() ? 'Given from the public vote.' : 'Waiting for the public vote — can be given after publishing.',
                'url' => route('admin.editions.voting.index', $edition),
            ],
            [
                'key' => 'certificates',
                'label' => 'Certificate designs are set up',
                'ok' => $undesigned === [],
                'blocking' => false,
                'detail' => $undesigned === [] ? 'All designed.' : 'Using the default design for: '.implode(', ', array_map(fn (CertificateType $t) => $t->label(), $undesigned)).'.',
                'url' => route('admin.editions.results.certificates', $edition),
            ],
        ];

        // The People's Choice line only for editions with a public vote deciding a prize.
        return array_values(array_filter($items, fn (array $item) => $item['key'] !== 'peoples_choice' || $publicVote->isNotEmpty()));
    }

    public function passes(Edition $edition): bool
    {
        return collect($this->check($edition))->every(fn (array $item) => $item['ok'] || ! $item['blocking']);
    }
}
