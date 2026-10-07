<?php

namespace App\Services\Marketing;

use App\Enums\CampaignSegment;
use App\Enums\CartStatus;
use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Models\Campaign;
use App\Models\Edition;
use App\Models\EmailSuppression;
use App\Models\NewsletterSubscriber;
use App\Models\NotifyRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Who a campaign reaches (Phase 24): the segment's addresses, one per address, minus
 * the suppression list and everyone who switched marketing email off. The same rules
 * are enforced again when each email leaves (App\Listeners\MailDeliverySubscriber).
 *
 * Account segments only take verified, active photographer accounts (no staff, no
 * sponsor viewers, nobody blocked or deleted).
 */
class CampaignAudience
{
    /**
     * @param  array{countries?: list<string>, categories?: list<int>}|null  $options
     * @return Collection<lowercase-string, array{name: string|null, locale: string|null}> email => details, before filtering
     */
    public function candidates(CampaignSegment $segment, ?array $options): Collection
    {
        if ($segment === CampaignSegment::Subscribers) {
            return NewsletterSubscriber::query()->active()->orderBy('id')->get(['email', 'locale'])
                ->mapWithKeys(fn (NewsletterSubscriber $s) => [Str::lower($s->email) => $this->recipient(null, $s->locale)]);
        }

        $users = $this->accounts();

        match ($segment) {
            CampaignSegment::LapsedEntrants => $this->lapsed($users),
            CampaignSegment::UnpaidCarts => $users->whereHas('carts', fn (Builder $q) => $q
                ->where('status', CartStatus::Open->value)->where('edition_id', $this->activeEdition()?->id)->whereHas('items')),
            CampaignSegment::Country => $users->whereIn('country', $options['countries'] ?? []),
            CampaignSegment::Category => $users->whereHas('entries', fn (Builder $q) => $q
                ->where('status', EntryStatus::Submitted->value)->whereIn('category_id', $options['categories'] ?? [])),
        };

        return $users->orderBy('id')->get(['id', 'name', 'email'])
            ->mapWithKeys(fn (User $u) => [Str::lower($u->email) => $this->recipient(Str::before($u->name, ' '), null)]);
    }

    /**
     * The final list: candidates without suppressed or opted-out addresses.
     *
     * @return Collection<lowercase-string, array{name: string|null, locale: string|null}>
     */
    public function recipients(Campaign $campaign): Collection
    {
        $candidates = $this->candidates($campaign->segment, $campaign->segment_options);
        $excluded = [];

        foreach ($candidates->keys()->chunk(1000) as $chunk) {
            $emails = $chunk->all();
            $excluded = [...$excluded, ...EmailSuppression::query()->whereIn('email', $emails)->pluck('email')->map(fn ($e) => Str::lower($e))->all()];

            // Marketing switched off in the account — unless the address also signed up for the newsletter or notify-me list.
            $onList = NewsletterSubscriber::query()->active()->whereIn('email', $emails)->pluck('email')
                ->merge(NotifyRequest::query()->confirmed()->whereIn('email', $emails)->pluck('email'))
                ->map(fn ($e) => Str::lower($e))->flip();
            User::query()->whereIn('email', $emails)->get(['id', 'email', 'notification_preferences'])
                ->reject(fn (User $u) => $u->wantsNotification('marketing') || $onList->has(Str::lower($u->email)))
                ->each(function (User $u) use (&$excluded) {
                    $excluded[] = Str::lower($u->email);
                });
        }

        return $candidates->except($excluded);
    }

    public function count(Campaign $campaign): int
    {
        return $this->recipients($campaign)->count();
    }

    /**
     * @return array{name: string|null, locale: string|null}
     */
    private function recipient(?string $name, ?string $locale): array
    {
        return ['name' => $name, 'locale' => $locale];
    }

    /**
     * Previous edition: the latest one before the active edition.
     */
    public function previousEdition(): ?Edition
    {
        $active = $this->activeEdition();

        return $active ? Edition::query()->where('year', '<', $active->year)->orderByDesc('year')->first() : null;
    }

    public function activeEdition(): ?Edition
    {
        $id = current_edition()?->id;

        return $id ? Edition::query()->find($id) : null;
    }

    /**
     * @param  Builder<User>  $users
     */
    private function lapsed(Builder $users): void
    {
        $previous = $this->previousEdition();
        $active = $this->activeEdition();

        if ($previous === null || $active === null) {
            $users->whereRaw('1 = 0');

            return;
        }

        $users->whereHas('entries', fn (Builder $q) => $q->where('edition_id', $previous->id)->where('status', EntryStatus::Submitted->value))
            ->whereDoesntHave('entries', fn (Builder $q) => $q->where('edition_id', $active->id)->where('status', EntryStatus::Submitted->value));
    }

    /**
     * Verified, active photographer accounts.
     *
     * @return Builder<User>
     */
    private function accounts(): Builder
    {
        return User::query()->whereNotNull('email_verified_at')->whereNull('anonymized_at')->whereNull('blocked_at')
            ->whereDoesntHave('roles', fn (Builder $q) => $q->whereIn('name', Role::values([...Role::staff(), Role::SponsorViewer])));
    }
}
