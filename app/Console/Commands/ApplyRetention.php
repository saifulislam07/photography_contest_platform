<?php

namespace App\Console\Commands;

use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\VotingStatus;
use App\Models\CookieConsent;
use App\Models\Edition;
use App\Models\EmailLog;
use App\Models\PressRequest;
use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\Upload;
use App\Services\Uploads\MultipartStorage;
use App\Settings\RetentionSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Spatie\Activitylog\Models\Activity;
use Throwable;

/**
 * Daily data retention (Settings → Privacy; both off by default):
 *
 * - Original files of non-selected entries are deleted N months after an
 *   edition's results. Thumbnails and previews stay. "Selected" is every
 *   submitted entry until Phase 18 adds awards and shortlists
 *   (RETENTION SLOT: narrow selectedStatuses() to winners then).
 * - Activity, email and cookie-consent logs older than N days are deleted.
 */
#[Signature('privacy:retention {--dry-run : Only count what would be deleted}')]
#[Description('Purge old original files and logs according to the retention settings (scheduled daily)')]
class ApplyRetention extends Command
{
    public function handle(RetentionSettings $settings, MultipartStorage $storage): int
    {
        $dry = (bool) $this->option('dry-run');
        $originals = $settings->purge_originals_after_months ? $this->purgeOriginals($settings->purge_originals_after_months, $storage, $dry) : 0;
        $logs = $settings->purge_logs_after_days ? $this->purgeLogs($settings->purge_logs_after_days, $dry) : 0;
        $press = $this->purgePressRequests($dry);
        $votes = $this->purgeVotes($dry);

        $this->info(($dry ? '[dry run] ' : '')."Originals purged: {$originals}; log rows deleted: {$logs}; press requests deleted: {$press}; public votes deleted: {$votes}.");

        return self::SUCCESS;
    }

    /**
     * Journalists' requests (name, outlet, email, IP) go 24 months after they were made,
     * once any access they gave has expired (Phase 21, docs/privacy-data-map.md).
     */
    private function purgePressRequests(bool $dry): int
    {
        $query = PressRequest::query()
            ->where('created_at', '<', now()->subMonths(24))
            ->where(fn ($q) => $q->whereNull('access_expires_at')->orWhere('access_expires_at', '<', now()));

        return $dry ? $query->count() : $query->delete();
    }

    /**
     * People's Choice votes (salted hashes, email domain): unconfirmed ones a week after
     * their link expired; all of a round's votes voting.retention_months after it closed —
     * the counts stay on public_voting_entries (Phase 22, docs/privacy-data-map.md).
     */
    private function purgeVotes(bool $dry): int
    {
        $unconfirmed = PublicVote::query()->whereNull('confirmed_at')->where('token_expires_at', '<', now()->subDays(7));
        $closedRounds = PublicVotingRound::query()->where('status', VotingStatus::Closed)
            ->where('closed_at', '<', now()->subMonths(max(1, (int) config('voting.retention_months'))))->pluck('id');
        $old = PublicVote::query()->whereIn('round_id', $closedRounds);

        return $dry ? $unconfirmed->count() + $old->count() : $unconfirmed->delete() + $old->delete();
    }

    /**
     * Entry statuses whose originals are kept.
     *
     * @return list<EntryStatus>
     */
    public static function selectedStatuses(): array
    {
        return [EntryStatus::Submitted];
    }

    private function purgeOriginals(int $months, MultipartStorage $storage, bool $dry): int
    {
        $count = 0;

        $editions = Edition::query()
            ->whereHas('phaseWindows', fn ($q) => $q->where('phase', EditionPhase::Results)->where('starts_at', '<=', now()->subMonths($months)))
            ->pluck('id');

        Upload::query()
            ->whereIn('edition_id', $editions)
            ->whereNull('original_purged_at')
            ->whereDoesntHave('entryImage.entry', fn ($q) => $q->whereIn('status', self::selectedStatuses()))
            ->lazyById(200, 'id')
            ->each(function (Upload $upload) use ($storage, $dry, &$count) {
                $count++;

                if ($dry) {
                    return;
                }

                try {
                    $storage->delete($upload->path);
                    $upload->forceFill(['original_purged_at' => now()])->save();
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $count;
    }

    private function purgeLogs(int $days, bool $dry): int
    {
        $before = now()->subDays($days);
        $queries = [
            Activity::query()->where('created_at', '<', $before),
            EmailLog::query()->where('created_at', '<', $before),
            CookieConsent::query()->where('created_at', '<', $before),
        ];

        return array_sum(array_map(fn ($query) => $dry ? $query->count() : $query->delete(), $queries));
    }
}
