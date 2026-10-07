<?php

namespace App\Services\Voting;

use App\Enums\VoteFlag;
use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Flags suspicious clusters among a round's counted votes (thresholds in config/voting.php):
 *
 * - same_ip / same_subnet: many different voters (email hashes) behind one IP address
 *   or one /24 · /48 network — counted per voter, since one person may vote in every category;
 * - burst: one entry receiving many votes within a few minutes;
 * - same_user_agent: one browser signature carrying an entry (many of its votes and most of them);
 * - no_user_agent: a request without one (scripts).
 *
 * Flags are recomputed from scratch on every scan; flagged votes keep counting until
 * staff void them. Voided votes keep the flags they had.
 */
class VoteScanner
{
    /**
     * @return int votes waiting for review after the scan
     */
    public function scan(PublicVotingRound $round): int
    {
        $limits = (array) config('voting.flags');
        $votes = PublicVote::query()->where('round_id', $round->id)->whereNotNull('confirmed_at')->whereNull('voided_at')
            ->toBase()->orderBy('confirmed_at')
            ->get(['id', 'entry_id', 'email_hash', 'ip_hash', 'confirm_ip_hash', 'subnet_hash', 'user_agent_hash', 'confirmed_at', 'flags', 'flagged_at']);

        /** @var array<int, list<string>> $flags vote id => flags */
        $flags = [];
        $add = function (iterable $ids, VoteFlag $flag) use (&$flags) {
            foreach ($ids as $id) {
                $flags[(int) $id][] = $flag->value;
            }
        };

        // Voters per IP (cast or confirmed from it) and per network.
        $voters = ['ip' => [], 'subnet' => []];
        foreach ($votes as $vote) {
            $voters['ip'][$vote->ip_hash][$vote->email_hash] = true;
            if ($vote->confirm_ip_hash && $vote->confirm_ip_hash !== $vote->ip_hash) {
                $voters['ip'][$vote->confirm_ip_hash][$vote->email_hash] = true;
            }
            $voters['subnet'][$vote->subnet_hash][$vote->email_hash] = true;
        }

        $sameIp = $votes->filter(fn ($v) => count($voters['ip'][$v->ip_hash]) >= (int) $limits['same_ip']
            || ($v->confirm_ip_hash && count($voters['ip'][$v->confirm_ip_hash] ?? []) >= (int) $limits['same_ip']));
        $add($sameIp->pluck('id'), VoteFlag::SameIp);
        $add($votes->filter(fn ($v) => count($voters['subnet'][$v->subnet_hash]) >= (int) $limits['same_subnet'])->pluck('id'), VoteFlag::SameSubnet);

        // One browser signature carrying an entry: at least N of its votes *and* most of them. Common
        // browser versions are shared by thousands of real voters, so a count alone is no signal.
        $perEntry = $votes->countBy('entry_id');
        $votes->whereNotNull('user_agent_hash')->groupBy(fn ($v) => $v->entry_id.'|'.$v->user_agent_hash)
            ->filter(fn ($group) => $group->count() >= (int) $limits['same_user_agent']
                && $group->count() / max(1, $perEntry[$group->first()->entry_id]) >= (float) $limits['same_user_agent_share'])
            ->each(fn ($group) => $add($group->pluck('id'), VoteFlag::SameUserAgent));
        $add($votes->whereNull('user_agent_hash')->pluck('id'), VoteFlag::NoUserAgent);

        // Bursts: a sliding window over each entry's confirmation times.
        $window = (int) $limits['burst_minutes'] * 60;
        $votes->groupBy('entry_id')->each(function ($group) use ($add, $window, $limits) {
            $times = $group->map(fn ($v) => [(int) $v->id, Carbon::parse($v->confirmed_at)->getTimestamp()])->values()->all();
            $start = 0;
            $burst = [];

            foreach ($times as $end => [, $at]) {
                while ($at - $times[$start][1] > $window) {
                    $start++;
                }
                if ($end - $start + 1 >= (int) $limits['burst_votes']) {
                    for ($i = $start; $i <= $end; $i++) {
                        $burst[$times[$i][0]] = true;
                    }
                }
            }

            $add(array_keys($burst), VoteFlag::Burst);
        });

        $this->write($votes, $flags);
        $round->forceFill(['scanned_at' => now()])->saveQuietly();

        return PublicVote::query()->where('round_id', $round->id)->awaitingReview()->count();
    }

    /**
     * Saves the changed flags, one UPDATE per distinct flag set.
     *
     * @param  Collection<int, stdClass>  $votes
     * @param  array<int, list<string>>  $flags
     */
    private function write(Collection $votes, array $flags): void
    {
        $changes = [];

        foreach ($votes as $vote) {
            $new = array_values(array_unique($flags[(int) $vote->id] ?? []));
            sort($new);
            $old = $vote->flags ? (array) json_decode((string) $vote->flags, true) : [];
            sort($old);

            if ($new !== $old) {
                $key = $new === [] ? '' : implode(',', $new);
                $changes[$key]['ids'][] = (int) $vote->id;
                $changes[$key]['newlyFlagged'][] = $vote->flagged_at === null ? (int) $vote->id : null;
            }
        }

        foreach ($changes as $key => $change) {
            $value = $key === '' ? null : json_encode(explode(',', $key));

            foreach (array_chunk($change['ids'], 500) as $ids) {
                PublicVote::query()->whereIn('id', $ids)->update(['flags' => $value, 'updated_at' => now()]);
            }

            $stamp = $key === '' ? $change['ids'] : array_values(array_filter($change['newlyFlagged']));

            foreach (array_chunk($stamp, 500) as $ids) {
                PublicVote::query()->whereIn('id', $ids)->update(['flagged_at' => $key === '' ? null : now()]);
            }
        }
    }
}
