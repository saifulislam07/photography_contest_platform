<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UploadDuplicate;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin → Duplicates: flags from the duplicate detector, side by side. Staff
 * dismiss a flag ("not a duplicate") or open the entry to reject/disqualify it
 * (which closes its flags as "actioned").
 */
class DuplicateController extends Controller
{
    public function index(Request $request, PrivateMediaUrls $media): View
    {
        $reviewed = $request->boolean('reviewed');

        $flags = UploadDuplicate::query()
            ->when($reviewed, fn ($q) => $q->whereNotNull('reviewed_at'), fn ($q) => $q->whereNull('reviewed_at'))
            ->with(['upload.user:id,name,email', 'upload.entryImage.entry', 'matchedUpload.user:id,name,email', 'matchedUpload.entryImage.entry'])
            ->orderByDesc('exact')->orderBy('distance')->latest('id')
            ->paginate(20)
            ->withQueryString();

        $viewer = $request->user();

        return view('admin::duplicates.index', [
            'flags' => $flags,
            'reviewed' => $reviewed,
            'urls' => $flags->getCollection()->mapWithKeys(fn (UploadDuplicate $flag) => [$flag->id => [
                $media->url($viewer, $flag->upload, 'thumb'),
                $media->url($viewer, $flag->matchedUpload, 'thumb'),
            ]]),
            'pending' => UploadDuplicate::query()->whereNull('reviewed_at')->count(),
        ]);
    }

    public function dismiss(Request $request, UploadDuplicate $duplicate): RedirectResponse
    {
        abort_if($duplicate->reviewed_at !== null, 409, 'This flag was already reviewed.');

        $duplicate->forceFill(['reviewed_at' => now(), 'review_outcome' => 'not_duplicate', 'reviewed_by' => $request->user()?->id])->save();

        activity('moderation')->performedOn($duplicate)->causedBy($request->user())->event('not_duplicate')
            ->withProperties(['upload_id' => $duplicate->upload_id, 'matched_upload_id' => $duplicate->matched_upload_id, 'distance' => $duplicate->distance])
            ->log('Duplicate flag dismissed (not a duplicate)');

        return back()->with('status', 'Marked as not a duplicate.');
    }
}
