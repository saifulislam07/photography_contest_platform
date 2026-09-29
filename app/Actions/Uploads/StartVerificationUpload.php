<?php

namespace App\Actions\Uploads;

use App\Enums\UploadStatus;
use App\Models\Upload;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starts a multipart upload of a verification file (RAW, original, release…)
 * for the entrant's own open verification request. Checked by extension and
 * size (config uploads.verification); stored under verification/.
 */
class StartVerificationUpload
{
    public function __construct(private readonly MultipartStorage $storage)
    {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $user, VerificationRequest $request, string $fileName, string $mime, int $size): Upload
    {
        $request->loadMissing('entry.edition');
        $entry = $request->entry;

        if ($entry->user_id !== $user->id) {
            abort(404);
        }

        if (! $request->acceptsFiles()) {
            throw ValidationException::withMessages(['file' => __('This verification request no longer accepts files.')]);
        }

        $name = Str::limit(basename(str_replace('\\', '/', $fileName)), 250, '');
        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));
        $config = (array) config('uploads.verification');

        if (! in_array($extension, (array) $config['extensions'], true)) {
            throw ValidationException::withMessages(['file' => __('.:ext files are not accepted here. Send the original, RAW or PDF files.', ['ext' => $extension ?: '?'])]);
        }

        if ($size < 1 || $size > (int) $config['max_bytes']) {
            throw ValidationException::withMessages(['file' => __('Files can be at most :mb MB.', ['mb' => intdiv((int) $config['max_bytes'], 1024 * 1024)])]);
        }

        if ($request->uploads()->whereNot('status', UploadStatus::Rejected)->count() >= (int) $config['max_files']) {
            throw ValidationException::withMessages(['file' => __('You can send at most :count files for this request.', ['count' => (int) $config['max_files']])]);
        }

        $id = (string) Str::uuid();
        $key = Upload::verificationKey($entry->edition->year, $user->id, $id, $extension);
        $mime = Str::lower($mime) ?: 'application/octet-stream';

        $upload = new Upload([
            'user_id' => $user->id,
            'edition_id' => $entry->edition_id,
            'category_id' => $entry->category_id,
            'purpose' => Upload::PURPOSE_VERIFICATION,
            'verification_request_id' => $request->id,
            'disk' => (string) config('uploads.disk'),
            'path' => $key,
            'original_name' => $name,
            'declared_mime' => mb_substr($mime, 0, 100),
            'declared_size' => $size,
        ]);
        $upload->id = $id;
        $upload->s3_upload_id = $this->storage->create($key, $mime);
        $upload->save();

        return $upload;
    }
}
