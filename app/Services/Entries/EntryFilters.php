<?php

namespace App\Services\Entries;

use App\Enums\AiDeclaration;
use App\Enums\EntryStatus;
use App\Models\Entry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The admin entries table filters, shared by the table and the entries export.
 */
class EntryFilters
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'edition' => ['nullable', 'integer'],
            'category' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::enum(EntryStatus::class)],
            'country' => ['nullable', 'string', 'size:2'],
            'duplicates' => ['nullable', 'in:1'],
            'ai' => ['nullable', Rule::enum(AiDeclaration::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Entry>
     */
    public function query(array $filters): Builder
    {
        return Entry::query()
            ->when($filters['edition'] ?? null, fn (Builder $q, $id) => $q->where('entries.edition_id', $id))
            ->when($filters['category'] ?? null, fn (Builder $q, $id) => $q->where('entries.category_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $q, $status) => $q->where('entries.status', $status))
            ->when($filters['ai'] ?? null, fn (Builder $q, $ai) => $q->where('entries.ai_declaration', $ai))
            ->when($filters['country'] ?? null, fn (Builder $q, $country) => $q->whereHas('user', fn (Builder $u) => $u->where('country', strtoupper($country))))
            ->when($filters['duplicates'] ?? null, fn (Builder $q) => $this->withOpenDuplicates($q))
            ->when($filters['from'] ?? null, fn (Builder $q, $from) => $q->where('entries.created_at', '>=', CarbonImmutable::parse($from)->startOfDay()))
            ->when($filters['to'] ?? null, fn (Builder $q, $to) => $q->where('entries.created_at', '<=', CarbonImmutable::parse($to)->endOfDay()))
            ->when($filters['q'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $inner) => $inner
                ->where('entries.code', 'like', "%{$term}%")
                ->orWhere('entries.title', 'like', "%{$term}%")
                ->orWhereHas('user', fn (Builder $u) => $u->where('email', 'like', "%{$term}%")->orWhere('name', 'like', "%{$term}%"))));
    }

    /**
     * Entries with an image involved in an unreviewed duplicate flag.
     *
     * @param  Builder<Entry>  $query
     * @return Builder<Entry>
     */
    public function withOpenDuplicates(Builder $query): Builder
    {
        return $query->whereHas('images', fn (Builder $images) => $images->whereIn('upload_id', self::flaggedUploadIds()));
    }

    /**
     * Upload ids on either side of an open duplicate flag.
     */
    public static function flaggedUploadIds(): QueryBuilder
    {
        return DB::table('upload_duplicates')->whereNull('reviewed_at')->select('upload_id')
            ->union(DB::table('upload_duplicates')->whereNull('reviewed_at')->select('matched_upload_id'));
    }
}
