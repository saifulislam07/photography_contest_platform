<?php

namespace App\Services\Entries;

use App\Models\Category;
use App\Models\Edition;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Age rules for entering an edition (ages are taken on the day of entering,
 * in the edition's timezone):
 *
 * - A date of birth is required when the edition has a minimum age or any
 *   youth category.
 * - Entrants must reach the edition's minimum age.
 * - Youth categories accept only ages in the edition's youth range.
 * - Entrants under 18 need a confirmed guardian consent before checkout
 *   (App\Actions\Privacy\RequestGuardianConsent).
 */
class AgePolicy
{
    public const ADULT_AGE = 18;

    public function requiresDateOfBirth(Edition $edition): bool
    {
        return $edition->settings->minimumAge !== null
            || $edition->categories()->where('is_youth', true)->exists();
    }

    public function ageOf(User $user, Edition $edition): ?int
    {
        $birth = $user->loadMissing('profile')->profile?->date_of_birth;

        if ($birth === null) {
            return null;
        }

        $today = CarbonImmutable::now($edition->timezone)->startOfDay();

        return (int) CarbonImmutable::parse($birth->toDateString(), $edition->timezone)->diffInYears($today);
    }

    /**
     * Under 18 on the day of entering. Unknown (no date of birth) counts as adult:
     * the date is only required where the rules need it.
     */
    public function isMinor(User $user, Edition $edition): bool
    {
        $age = $this->ageOf($user, $edition);

        return $age !== null && $age < self::ADULT_AGE;
    }

    /**
     * Form errors for entering this category (empty when allowed).
     *
     * @return array<string, string>
     */
    public function errors(User $user, Category $category): array
    {
        $user->loadMissing('profile');
        // Explicit load: categories often come from a collection (lazy loading is off there).
        $edition = $category->loadMissing('edition')->edition;
        $settings = $edition->settings;
        $age = $this->ageOf($user, $edition);

        if ($age === null) {
            return $this->requiresDateOfBirth($edition)
                ? ['account' => __('Please add your date of birth to your profile before entering.')]
                : [];
        }

        if ($settings->minimumAge !== null && $age < $settings->minimumAge) {
            return ['account' => __('Entrants must be at least :age years old.', ['age' => $settings->minimumAge])];
        }

        if ($category->is_youth && ($age < $settings->youthMinAge || $age > $settings->youthMaxAge)) {
            return ['category' => __('This youth category is open to entrants aged :min to :max.', ['min' => $settings->youthMinAge, 'max' => $settings->youthMaxAge])];
        }

        return [];
    }
}
