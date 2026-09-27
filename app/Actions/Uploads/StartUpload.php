<?php

namespace App\Actions\Uploads;

use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks what the browser declares (type, size) against the category rules,
 * records the upload and starts the S3 multipart upload.
 */
class StartUpload
{
    public function __construct(private readonly MultipartStorage $storage)
    {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Edition $edition, Category $category, string $fileName, string $mime, int $size): Upload
    {
        $mime = Str::lower($mime);
        $errors = $category->uploadRules()->declaredFileErrors($mime, $size);

        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => $errors]);
        }

        $pending = Upload::query()->where('user_id', $user->id)->where('status', UploadStatus::Pending)->count();

        if ($pending >= (int) config('uploads.max_pending_per_user')) {
            throw ValidationException::withMessages(['file' => __('You have too many unfinished uploads. Let them finish or remove some first.')]);
        }

        /** @var array<string, string> $extensions */
        $extensions = config('uploads.extensions');
        $id = (string) Str::uuid();
        $key = Upload::originalKey($edition->year, $user->id, $id, $extensions[$mime] ?? 'bin');

        $upload = new Upload([
            'user_id' => $user->id,
            'edition_id' => $edition->id,
            'category_id' => $category->id,
            'disk' => (string) config('uploads.disk'),
            'path' => $key,
            // Kept for the owner's reference only; storage keys never contain it.
            'original_name' => Str::limit(basename(str_replace('\\', '/', $fileName)), 250, ''),
            'declared_mime' => $mime,
            'declared_size' => $size,
        ]);
        $upload->id = $id;
        $upload->s3_upload_id = $this->storage->create($key, $mime);
        $upload->save();

        return $upload;
    }
}
