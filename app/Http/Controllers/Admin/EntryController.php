<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Moderation\ModerateEntry;
use App\Enums\AiDeclaration;
use App\Enums\EntryStatus;
use App\Enums\ExportType;
use App\Enums\ModerationAction;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateExport;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Models\Export;
use App\Models\Upload;
use App\Models\UploadDuplicate;
use App\Services\Entries\EntryFilters;
use App\Services\Uploads\PrivateMediaUrls;
use App\Settings\ModerationSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/**
 * Admin → Entries: filterable table with bulk moderation, entry detail with
 * images, EXIF, duplicate matches, order and history.
 */
class EntryController extends Controller
{
    public function __construct(
        private readonly EntryFilters $filters,
        private readonly PrivateMediaUrls $media,
    ) {
        //
    }

    public function index(Request $request): View
    {
        $filters = $request->validate(EntryFilters::rules());
        $filters['edition'] ??= current_edition()?->id;

        $entries = $this->filters->query($filters)
            ->with(['user:id,name,email,country', 'category', 'images' => fn ($q) => $q->with('upload')->limit(1)])
            ->withCount('images')
            ->latest('entries.id')
            ->paginate(50)
            ->withQueryString();

        $flagged = $this->flaggedEntryIds($entries->getCollection());

        return view('admin::entries.index', [
            'entries' => $entries,
            'filters' => $filters,
            'flagged' => $flagged,
            'thumbs' => $entries->getCollection()->mapWithKeys(fn (Entry $entry) => [
                $entry->id => ($upload = $entry->images->first()?->upload) ? $this->media->url($request->user(), $upload, 'thumb') : null,
            ]),
            'editions' => Edition::query()->orderByDesc('year')->pluck('name', 'id'),
            'categories' => Category::query()->where('edition_id', $filters['edition'])->ordered()->get(),
            'statuses' => EntryStatus::cases(),
            'aiOptions' => AiDeclaration::cases(),
            'actions' => $this->allowedActions($request),
            'reasons' => app(ModerationSettings::class),
        ]);
    }

    public function show(Request $request, Entry $entry): View
    {
        $entry->load(['user.profile', 'category', 'edition', 'moderator:id,name', 'images.upload']);
        $viewer = $request->user();
        $uploadIds = $entry->images->pluck('upload_id');

        $duplicates = UploadDuplicate::query()
            ->where(fn ($q) => $q->whereIn('upload_id', $uploadIds)->orWhereIn('matched_upload_id', $uploadIds))
            ->with(['upload.entryImage.entry.user', 'matchedUpload.entryImage.entry.user'])
            ->latest('id')->get()
            ->map(function (UploadDuplicate $flag) use ($uploadIds, $viewer) {
                $mine = $uploadIds->contains($flag->upload_id) ? $flag->upload : $flag->matchedUpload;
                $other = $uploadIds->contains($flag->upload_id) ? $flag->matchedUpload : $flag->upload;

                return [
                    'flag' => $flag,
                    'mine' => $mine,
                    'other' => $other,
                    'mineUrl' => $this->media->url($viewer, $mine, 'thumb'),
                    'otherUrl' => $this->media->url($viewer, $other, 'thumb'),
                    'otherEntry' => $other->entryImage?->entry,
                ];
            });

        $history = Activity::query()
            ->where('subject_type', $entry->getMorphClass())->where('subject_id', $entry->id)
            ->with('causer')->latest('id')->limit(50)->get();

        return view('admin::entries.show', [
            'entry' => $entry,
            'images' => $entry->images->map(fn (EntryImage $image) => [
                'image' => $image,
                'upload' => $image->upload,
                'preview' => $this->media->url($viewer, $image->upload, 'preview'),
                'exif' => $this->exif($image->upload),
            ]),
            'duplicates' => $duplicates,
            'order' => $entry->paidOrder(),
            'history' => $history,
            'actions' => collect($this->allowedActions($request))->filter(fn (ModerationAction $a) => in_array($entry->status, $a->allowedFrom(), true))->values(),
            'reasons' => app(ModerationSettings::class),
        ]);
    }

    public function moderate(Request $request, Entry $entry, ModerateEntry $moderate): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::enum(ModerationAction::class)],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $action = ModerationAction::from($data['action']);

        try {
            $moderate->handle($entry, $action, $request->user(), $data['reason']);
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }

        $message = "Entry {$entry->code} {$action->pastTense()}; the entrant has been emailed.";

        if ($action === ModerationAction::Reject && ($order = $entry->paidOrder()) && $request->user()?->can('refunds.issue')) {
            return redirect()->route('admin.entries.show', $entry)->with('status', $message)
                ->with('refundPrompt', ['number' => $order->number, 'url' => route('admin.orders.show', $order)]);
        }

        return redirect()->route('admin.entries.show', $entry)->with('status', $message);
    }

    /**
     * Apply one action with one reason to the selected entries; entries in the
     * wrong status are skipped and reported.
     */
    public function bulk(Request $request, ModerateEntry $moderate): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::enum(ModerationAction::class)],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $action = ModerationAction::from($data['action']);

        abort_unless($request->user()?->can($action->permission()), 403);

        $done = 0;
        $skipped = [];

        foreach (Entry::query()->whereIn('id', $data['ids'])->get() as $entry) {
            try {
                $moderate->handle($entry, $action, $request->user(), $data['reason']);
                $done++;
            } catch (ValidationException) {
                $skipped[] = $entry->code;
            }
        }

        $message = "{$done} ".str('entry')->plural($done)." {$action->pastTense()}.";

        if ($skipped !== []) {
            $message .= ' Skipped (wrong status): '.implode(', ', array_slice($skipped, 0, 10)).(count($skipped) > 10 ? '…' : '');
        }

        return back()->with($done > 0 ? 'status' : 'error', $message);
    }

    public function export(Request $request): RedirectResponse
    {
        $filters = $request->validate([...EntryFilters::rules(), 'format' => ['required', Rule::in(array_keys(Export::FORMATS))]]);
        $format = $filters['format'];
        unset($filters['format']);

        $export = Export::query()->create([
            'user_id' => $request->user()?->id,
            'type' => ExportType::Entries,
            'format' => $format,
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
        ]);

        GenerateExport::dispatch($export);

        return redirect()->route('admin.exports.index')->with('status', 'The export is being generated — we will email you when it is ready.');
    }

    /**
     * @return list<ModerationAction>
     */
    private function allowedActions(Request $request): array
    {
        return array_values(array_filter(ModerationAction::cases(), fn (ModerationAction $a) => (bool) $request->user()?->can($a->permission())));
    }

    /**
     * Ids of the given entries that have an open duplicate flag.
     *
     * @param  Collection<int, Entry>  $entries
     * @return list<int>
     */
    private function flaggedEntryIds(Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        return EntryImage::query()
            ->whereIn('entry_id', $entries->pluck('id'))
            ->whereIn('upload_id', EntryFilters::flaggedUploadIds())
            ->distinct()->pluck('entry_id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The EXIF facts worth showing (GPS only as yes/no — coordinates are never stored).
     *
     * @return array<string, string>
     */
    private function exif(?Upload $upload): array
    {
        $meta = (array) ($upload->meta ?? []);
        $camera = trim(($meta['camera_make'] ?? '').' '.($meta['camera_model'] ?? ''));

        return array_filter([
            'Camera' => $camera,
            'Lens' => (string) ($meta['lens'] ?? ''),
            'Focal length' => isset($meta['focal_length_mm']) ? $meta['focal_length_mm'].' mm' : '',
            'Aperture' => isset($meta['aperture']) ? 'f/'.$meta['aperture'] : '',
            'Shutter' => (string) ($meta['shutter'] ?? ''),
            'ISO' => (string) ($meta['iso'] ?? ''),
            'Taken' => (string) ($meta['taken_at'] ?? ''),
            'Software' => (string) ($meta['software'] ?? ''),
            'GPS in file' => isset($meta['gps_present']) ? ($meta['gps_present'] ? 'Yes (stripped)' : 'No') : '',
            'Size' => $upload?->width ? "{$upload->width} × {$upload->height} px" : '',
            'Colour profile' => (string) ($meta['colour_profile'] ?? ''),
        ], fn (string $value) => $value !== '');
    }
}
