<?php

namespace App\Services\Marketing;

use App\Enums\EntryStatus;
use App\Enums\ShareCardType;
use App\Models\Award;
use App\Models\Entry;
use App\Models\ShareCard;
use App\Services\Uploads\UploadFiles;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Which share cards an entry may have, and their text (Phase 24):
 *
 * - "I entered" once the entry is submitted (paid);
 * - "Shortlisted" (or "Finalist", "Honorable mention") and "Winner" only after the
 *   edition's results are published — the embargo; never before.
 *
 * Cards live on the public disk under `share-cards/{random}/…`, so they can be shared.
 */
class ShareCards
{
    public function __construct(private readonly GeneralSettings $general)
    {
        //
    }

    /**
     * @return list<ShareCardType>
     */
    public function allowed(Entry $entry): array
    {
        if ($entry->status !== EntryStatus::Submitted) {
            return [];
        }

        $types = [ShareCardType::Entered];
        $edition = $entry->edition;

        if ($edition->resultsArePublished() && ($result = $entry->result()->first()) !== null) {
            $result = ShareCardType::forResult($result->stage, Award::query()->where('entry_id', $entry->id)->exists());

            if ($result !== null) {
                $types[] = $result;
            }
        }

        return $types;
    }

    /**
     * @return array{eyebrow: string, headline: string, lines: list<string>, footer: string}
     */
    public function text(Entry $entry, ShareCardType $type): array
    {
        $entry->loadMissing(['edition', 'category', 'result', 'images']);
        $edition = $entry->edition;
        $title = $entry->title ?: ($entry->images->first()->title ?? null);
        $award = $type === ShareCardType::Winner
            ? Award::query()->where('entry_id', $entry->id)->with('prize')->orderBy('sort_order')->first()
            : null;

        $headline = match ($type) {
            ShareCardType::Entered => __('I entered'),
            ShareCardType::Shortlisted => __($entry->result?->stage->label() ?? 'Shortlisted'),
            ShareCardType::Winner => __('Winner'),
        };

        $lines = match ($type) {
            ShareCardType::Entered => [$edition->name, (string) $entry->category->name],
            ShareCardType::Shortlisted => [$edition->name, (string) $entry->category->name],
            ShareCardType::Winner => [$award ? $award->title() : (string) $entry->category->name, $edition->name],
        };

        if ($type->isResult() && $title) {
            $lines[] = '“'.$title.'”';
        }

        return [
            'eyebrow' => $this->general->site_name,
            'headline' => $headline,
            'lines' => $lines,
            'footer' => (string) parse_url(url('/'), PHP_URL_HOST),
        ];
    }

    /**
     * The watermarked public image of the entry's first photograph.
     */
    public function photo(Entry $entry): ?string
    {
        $upload = $entry->images()->with('upload')->orderBy('position')->first()?->upload;

        if ($upload === null) {
            return null;
        }

        $disk = Storage::disk(UploadFiles::diskFor('public'));
        $key = UploadFiles::derivativeKeys($upload->id)['public'];

        // A storage hiccup must never break whatever queued the cards (e.g. a paid order);
        // missing cards are drawn again when the photographer opens their share cards.
        try {
            return $disk->exists($key) ? (string) $disk->get($key) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public static function path(Entry $entry, ShareCardType $type, string $format): string
    {
        return 'share-cards/'.Str::random(24).'/'.Str::slug($entry->code)."-{$type->value}-{$format}.jpg";
    }

    public function delete(ShareCard $card): void
    {
        Storage::disk('public')->delete($card->path);
        $card->delete();
    }
}
