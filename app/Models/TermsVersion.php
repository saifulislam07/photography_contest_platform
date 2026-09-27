<?php

namespace App\Models;

use App\Enums\TermsType;
use App\Models\Concerns\SanitizesHtmlTranslations;
use Database\Factories\TermsVersionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * One version of a legal text. Once published it is immutable: acceptances point at it.
 *
 * @property TermsType $type
 * @property Carbon|null $published_at
 */
#[Fillable(['type', 'version', 'body', 'summary', 'requires_reacceptance'])]
class TermsVersion extends Model
{
    /** @use HasFactory<TermsVersionFactory> */
    use HasFactory, HasTranslations, LogsActivity, SanitizesHtmlTranslations;

    /** @var list<string> */
    public array $translatable = ['body', 'summary'];

    protected static function booted(): void
    {
        static::updating(function (TermsVersion $version) {
            // Only publishing may touch a published version.
            if ($version->getOriginal('published_at') !== null && $version->isDirty(['type', 'version', 'body', 'summary', 'requires_reacceptance'])) {
                throw new LogicException('A published terms version cannot be changed. Publish a new version instead.');
            }
        });

        static::deleting(function (TermsVersion $version) {
            if ($version->published_at !== null) {
                throw new LogicException('A published terms version cannot be deleted.');
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => TermsType::class,
            'requires_reacceptance' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected function sanitizedHtmlAttributes(): array
    {
        return ['body'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('terms')->logOnly(['type', 'version', 'requires_reacceptance', 'published_at'])->logOnlyDirty();
    }

    /**
     * @return HasMany<TermsAcceptance, $this>
     */
    public function acceptances(): HasMany
    {
        return $this->hasMany(TermsAcceptance::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lessThanOrEqualTo(now());
    }
}
