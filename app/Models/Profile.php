<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Photographer profile (1:1 with User). The country lives on users.country.
 *
 * @property Carbon|null $date_of_birth
 * @property bool $show_in_gallery
 */
#[Fillable(['display_name', 'city', 'bio', 'website', 'instagram', 'date_of_birth', 'phone', 'show_in_gallery'])]
class Profile extends Model implements HasMedia
{
    use InteractsWithMedia, LogsActivity;

    public const AVATAR = 'avatar';

    /** Fields counted by the completeness indicator (label shown to the user). */
    public const COMPLETENESS_FIELDS = [
        'display_name' => 'Display name',
        'country' => 'Country',
        'city' => 'City',
        'bio' => 'Short bio',
        'links' => 'Website or Instagram',
        'avatar' => 'Profile photo',
        'date_of_birth' => 'Date of birth',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'show_in_gallery' => 'boolean'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Date of birth and phone are personal data: log that they changed, not their values.
        return LogOptions::defaults()
            ->useLogName('profile')
            ->logOnly(['display_name', 'city', 'bio', 'website', 'instagram'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::AVATAR)->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->nonQueued()->fit(Fit::Crop, 256, 256)->format('webp');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function avatarUrl(): ?string
    {
        return $this->getFirstMediaUrl(self::AVATAR, 'thumb') ?: null;
    }

    /**
     * Which completeness items are done.
     *
     * @return array<string, bool>
     */
    public function completenessChecklist(User $user): array
    {
        return [
            'display_name' => filled($this->display_name),
            'country' => filled($user->country),
            'city' => filled($this->city),
            'bio' => filled($this->bio),
            'links' => filled($this->website) || filled($this->instagram),
            'avatar' => $this->getFirstMedia(self::AVATAR) !== null,
            'date_of_birth' => $this->date_of_birth !== null,
        ];
    }

    /**
     * 0–100.
     */
    public function completeness(User $user): int
    {
        $checklist = $this->completenessChecklist($user);

        return (int) round(100 * count(array_filter($checklist)) / count($checklist));
    }
}
