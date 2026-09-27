<?php

namespace App\Services\Entries;

use App\Enums\EntryStatus;
use App\Models\Category;
use App\Models\Entry;
use App\Models\User;

/**
 * The per-user, per-category entry limit. Entries in the cart and submitted ones
 * use up the allowance; drafts do not.
 */
class EntryAllowance
{
    public function used(User $user, Category $category, ?Entry $except = null): int
    {
        return Entry::query()
            ->where('user_id', $user->id)
            ->where('category_id', $category->id)
            ->status(EntryStatus::countingTowardsLimit())
            ->when($except?->exists, fn ($query) => $query->whereKeyNot($except?->id))
            ->count();
    }

    public function remaining(User $user, Category $category, ?Entry $except = null): int
    {
        return max(0, $category->max_entries_per_user - $this->used($user, $category, $except));
    }
}
