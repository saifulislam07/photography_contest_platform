<?php

namespace App\Services;

use App\Enums\TermsType;
use App\Models\TermsAcceptance;
use App\Models\TermsVersion;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Versioned legal texts and who accepted what.
 *
 * A user must (re-)accept the current version of a type when:
 *  - they never accepted any version of that type (e.g. Google sign-ups), or
 *  - a version published after the one they accepted requires re-acceptance.
 * Minor versions (requires_reacceptance = false) never force anyone.
 */
class TermsService
{
    /**
     * The latest published version of each type that has one.
     *
     * @return Collection<string, TermsVersion> keyed by type value
     */
    public function current(): Collection
    {
        return TermsVersion::query()
            ->published()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->unique(fn (TermsVersion $version) => $version->type->value)
            ->keyBy(fn (TermsVersion $version) => $version->type->value);
    }

    public function currentFor(TermsType $type): ?TermsVersion
    {
        return $this->current()->get($type->value);
    }

    /**
     * Versions this user must accept before using the user panel.
     *
     * @return Collection<int, TermsVersion>
     */
    public function pendingFor(User $user): Collection
    {
        $current = $this->current();

        if ($current->isEmpty()) {
            return new Collection;
        }

        $accepted = TermsAcceptance::query()
            ->where('user_id', $user->id)
            ->with('termsVersion')
            ->get()
            ->map(fn (TermsAcceptance $acceptance) => $acceptance->termsVersion)
            ->filter();

        return $current->values()->filter(function (TermsVersion $version) use ($accepted) {
            if ($accepted->contains('id', $version->id)) {
                return false;
            }

            /** @var TermsVersion|null $lastAccepted */
            $lastAccepted = $accepted
                ->filter(fn (TermsVersion $old) => $old->type === $version->type)
                ->sortByDesc(fn (TermsVersion $old) => $old->published_at?->getTimestamp())
                ->first();

            if ($lastAccepted === null) {
                return true; // never accepted this type
            }

            // Anything published after their accepted version that demands re-acceptance?
            return TermsVersion::query()
                ->published()
                ->where('type', $version->type)
                ->where('published_at', '>', $lastAccepted->published_at)
                ->where('requires_reacceptance', true)
                ->exists();
        })->values();
    }

    /**
     * Record acceptance of the given versions (idempotent).
     *
     * @param  iterable<TermsVersion>  $versions
     */
    public function accept(User $user, iterable $versions, ?Request $request = null): void
    {
        $request ??= request();

        foreach ($versions as $version) {
            TermsAcceptance::query()->firstOrCreate(
                ['user_id' => $user->id, 'terms_version_id' => $version->id],
                [
                    'ip' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 255),
                    'accepted_at' => now(),
                ],
            );

            activity('terms')->causedBy($user)->performedOn($version)->event('accepted')
                ->withProperties(['type' => $version->type->value, 'version' => $version->version])
                ->log("Accepted {$version->type->label()} {$version->version}");
        }

        $user->forceFill(['terms_accepted_at' => now()])->save();
    }
}
