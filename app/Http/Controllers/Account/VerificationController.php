<?php

namespace App\Http\Controllers\Account;

use App\Actions\Verification\SubmitVerification;
use App\Enums\UploadStatus;
use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The entrant's side of a verification request: what is asked, upload the
 * files (RAW allowed), add notes, hand in.
 */
class VerificationController extends Controller
{
    public function show(Request $request, VerificationRequest $verification, PrivateMediaUrls $media): Response
    {
        $user = $this->owner($request, $verification);
        $verification->load(['entry.category', 'entry.images.upload', 'entry.edition', 'uploads']);
        $entry = $verification->entry;

        seo()->title(__('Verify your entry'))->noindex();

        return Inertia::render('User/Verification', [
            'request' => [
                'id' => $verification->id,
                'status' => $verification->status->value,
                'statusLabel' => __($verification->status->label()),
                'items' => array_map(fn (string $label) => __($label), $verification->itemLabels()),
                'message' => $verification->message,
                'dueAt' => $verification->due_at->toIso8601ZuluString(),
                'timezone' => $entry->edition->timezone,
                'notes' => $verification->user_notes,
                'submittedAt' => $verification->submitted_at?->toIso8601ZuluString(),
                'acceptsFiles' => $verification->acceptsFiles(),
            ],
            'entry' => [
                'code' => $entry->code,
                'title' => $entry->title,
                'category' => (string) $entry->category->name,
                'thumb' => ($upload = $entry->images->first()?->upload) ? $media->url($user, $upload, 'thumb') : null,
            ],
            'files' => $verification->uploads->where('status', '!=', UploadStatus::Rejected)->sortBy('created_at')->values()
                ->map(fn (Upload $upload) => [
                    'id' => $upload->id,
                    'name' => $upload->original_name,
                    'size' => $upload->declared_size,
                    'status' => $upload->status->value,
                ]),
            'rules' => [
                'extensions' => config('uploads.verification.extensions'),
                'maxFileBytes' => (int) config('uploads.verification.max_bytes'),
                'maxFiles' => (int) config('uploads.verification.max_files'),
            ],
        ]);
    }

    public function submit(Request $request, VerificationRequest $verification, SubmitVerification $submit): RedirectResponse
    {
        $this->owner($request, $verification);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        $submit->handle($verification, $data['notes'] ?? null);

        return back()->with('status', 'verification-submitted');
    }

    private function owner(Request $request, VerificationRequest $verification): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($verification->entry()->where('user_id', $user->id)->exists(), 404);

        return $user;
    }
}
