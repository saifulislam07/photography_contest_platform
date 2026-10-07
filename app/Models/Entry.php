<?php

namespace App\Models;

use App\Enums\AiDeclaration;
use App\Enums\CategoryType;
use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use Database\Factories\EntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A photographer's entry in one category: a single image or a series.
 * Status changes go through the Actions in app/Actions/Entries.
 *
 * @property CategoryType $type
 * @property EntryStatus $status
 * @property AiDeclaration $ai_declaration
 * @property Carbon|null $submitted_at
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $moderated_at
 */
#[Fillable(['title', 'statement', 'ai_declaration', 'editing_declaration_accepted'])]
class Entry extends Model
{
    /** @use HasFactory<EntryFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $attributes = [
        'status' => 'draft',
        'ai_declaration' => 'none',
        'editing_declaration_accepted' => false,
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => CategoryType::class,
            'status' => EntryStatus::class,
            'ai_declaration' => AiDeclaration::class,
            'editing_declaration_accepted' => 'boolean',
            'submitted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'moderated_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('entries')
            ->logOnly(['status', 'category_id', 'title', 'ai_declaration'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Images in their series order.
     *
     * @return HasMany<EntryImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(EntryImage::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasOne<EntryResult, $this>
     */
    public function result(): HasOne
    {
        return $this->hasOne(EntryResult::class);
    }

    /**
     * Share images of the entry (Phase 24).
     *
     * @return HasMany<ShareCard, $this>
     */
    public function shareCards(): HasMany
    {
        return $this->hasMany(ShareCard::class);
    }

    /**
     * @return HasMany<Award, $this>
     */
    public function awards(): HasMany
    {
        return $this->hasMany(Award::class);
    }

    /**
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /**
     * The order that paid for this entry (paid or partly refunded), if any.
     */
    public function paidOrder(): ?Order
    {
        return Order::query()
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->whereHas('items', fn (Builder $items) => $items->where('entry_id', $this->id))
            ->latest('paid_at')
            ->first();
    }

    /**
     * @param  Builder<self>  $query
     * @param  EntryStatus|list<EntryStatus>  $status
     */
    public function scopeStatus(Builder $query, EntryStatus|array $status): void
    {
        $query->whereIn('status', array_map(fn (EntryStatus $s) => $s->value, is_array($status) ? $status : [$status]));
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }

    public function isSeries(): bool
    {
        return $this->type === CategoryType::Series;
    }
}
