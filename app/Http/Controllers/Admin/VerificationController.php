<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Verification\DecideVerification;
use App\Actions\Verification\RequestVerification;
use App\Enums\UploadStatus;
use App\Enums\VerificationItem;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Uploads\PrivateMediaUrls;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Admin → Verification: ask shortlisted entrants for proof, review what they
 * send next to the entry (with an EXIF comparison) and decide.
 */
class VerificationController extends Controller
{
    /** EXIF fields compared between the entry image and the files sent. */
    public const COMPARED = [
        'camera_make' => 'Camera make',
        'camera_model' => 'Camera model',
        'lens' => 'Lens',
        'focal_length_mm' => 'Focal length',
        'aperture' => 'Aperture',
        'shutter' => 'Shutter',
        'iso' => 'ISO',
        'taken_at' => 'Taken',
        'software' => 'Software',
    ];

    public function index(Request $request): View
    {
        $status = VerificationStatus::tryFrom((string) $request->query('status'));

        return view('admin::verification.index', [
            'requests' => VerificationRequest::query()
                ->with(['entry.user:id,name,email', 'entry.category'])
                ->withCount(['uploads' => fn ($q) => $q->where('status', UploadStatus::Ready)])
                ->when($status, fn ($q, $s) => $q->where('status', $s))
                // Things to decide first: submitted and expired.
                ->orderByRaw("FIELD(status, 'submitted', 'expired', 'requested', 'failed', 'verified')")
                ->orderBy('due_at')
                ->paginate(50)->withQueryString(),
            'status' => $status,
            'counts' => VerificationRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /**
     * Ask one or many entries (e.g. the shortlist selected on a results page).
     */
    public function store(Request $request, RequestVerification $verify): RedirectResponse
    {
        $data = $request->validate([
            'entry_ids' => ['required', 'array', 'min:1', 'max:500'],
            'entry_ids.*' => ['integer'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => [Rule::enum(VerificationItem::class)],
            'message' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['required', 'date'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $result = $verify->handle(
            array_map('intval', $data['entry_ids']),
            array_map(fn (string $item) => VerificationItem::from($item), $data['items']),
            $data['message'] ?? null,
            CarbonImmutable::parse($data['due_at'], (string) (current_edition()->timezone ?? config('app.timezone')))->utc(),
            $user,
        );

        $message = "{$result['created']} verification ".str('request')->plural($result['created']).' sent.';

        if ($result['skipped'] !== []) {
            $message .= ' Skipped (already asked or not submitted): '.implode(', ', array_slice($result['skipped'], 0, 10)).'.';
        }

        return back()->with('status', $message);
    }

    public function show(Request $request, VerificationRequest $verification, PrivateMediaUrls $media): View
    {
        $verification->load(['entry.user', 'entry.category', 'entry.images.upload', 'uploads', 'decider:id,name']);
        $viewer = $request->user();
        $entryImage = $verification->entry->images->first()?->upload;

        return view('admin::verification.show', [
            'verification' => $verification,
            'entryPreview' => $entryImage ? $media->url($viewer, $entryImage, 'preview') : null,
            'entryMeta' => (array) ($entryImage->meta ?? []),
            'entryUpload' => $entryImage,
            'files' => $verification->uploads->sortBy('created_at')->values()->map(fn (Upload $upload) => [
                'upload' => $upload,
                'thumb' => $upload->status === UploadStatus::Ready && isset($upload->meta['derivatives']['thumb']) ? $media->url($viewer, $upload, 'thumb') : null,
                'meta' => (array) ($upload->meta ?? []),
            ]),
            'compared' => self::COMPARED,
        ]);
    }

    /**
     * A short-lived link to the original file the entrant sent.
     */
    public function download(VerificationRequest $verification, Upload $upload): RedirectResponse
    {
        abort_unless($upload->verification_request_id === $verification->id && $upload->status === UploadStatus::Ready, 404);

        activity('verification')->causedBy(request()->user())->performedOn($verification)->event('file_downloaded')
            ->withProperties(['upload' => $upload->id])->log('Verification file downloaded');

        return redirect()->away(Storage::disk($upload->disk)->temporaryUrl($upload->path, now()->addMinutes(10), [
            'ResponseContentDisposition' => 'attachment; filename="'.addcslashes($upload->original_name, '"\\').'"',
        ]));
    }

    public function decide(Request $request, VerificationRequest $verification, DecideVerification $decide): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['verified', 'failed'])],
            'reason' => ['required_if:decision,failed', 'nullable', 'string', 'max:500'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $decide->handle($verification, $data['decision'] === 'verified', (string) ($data['reason'] ?? ''), $user);

        return back()->with('status', $data['decision'] === 'verified'
            ? 'Verified — the entrant has been told.'
            : 'Failed — the entry is disqualified and the entrant has been emailed.');
    }
}
