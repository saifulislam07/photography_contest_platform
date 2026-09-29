<?php

namespace App\Http\Controllers;

use App\Actions\Uploads\CompleteUpload;
use App\Actions\Uploads\StartUpload;
use App\Actions\Uploads\StartVerificationUpload;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Upload;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Services\CurrentEdition;
use App\Services\Uploads\MultipartStorage;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * JSON API behind <PhotoUploader> (Uppy AWS S3 multipart). The browser sends
 * file bytes straight to storage with presigned part URLs; PHP only signs,
 * records and verifies.
 */
class UploadController extends Controller
{
    public function store(Request $request, StartUpload $startUpload, CurrentEdition $currentEdition): JsonResponse
    {
        /** @var Edition $edition */
        $edition = $currentEdition->model();

        $data = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('edition_id', $edition->id)->where('is_active', true)],
            'filename' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'max:100'],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        $upload = $startUpload->handle(
            $this->user($request),
            $edition,
            Category::query()->findOrFail($data['category_id']),
            $data['filename'],
            $data['type'],
            (int) $data['size'],
        );

        return response()->json([
            'uploadId' => $upload->s3_upload_id,
            'key' => $upload->path,
            'upload' => $upload->toClientArray(),
        ], 201);
    }

    /**
     * Verification files for the entrant's own open request (works after entries close).
     */
    public function storeVerification(Request $request, StartVerificationUpload $start): JsonResponse
    {
        $data = $request->validate([
            'verification_request_id' => ['required', 'integer'],
            'filename' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:100'],
            'size' => ['required', 'integer', 'min:1'],
        ]);

        $verification = VerificationRequest::query()->findOrFail($data['verification_request_id']);
        $upload = $start->handle($this->user($request), $verification, $data['filename'], (string) ($data['type'] ?? ''), (int) $data['size']);

        return response()->json([
            'uploadId' => $upload->s3_upload_id,
            'key' => $upload->path,
            'upload' => $upload->toClientArray(),
        ], 201);
    }

    public function signPart(Request $request, Upload $upload, MultipartStorage $storage): JsonResponse
    {
        $this->ensurePending($request, $upload);

        $data = $request->validate(['partNumber' => ['required', 'integer', 'between:1,10000']]);

        return response()->json([
            'url' => $storage->signPart($upload->path, (string) $upload->s3_upload_id, (int) $data['partNumber'], (int) config('uploads.part_url_ttl_minutes')),
        ]);
    }

    public function listParts(Request $request, Upload $upload, MultipartStorage $storage): JsonResponse
    {
        $this->ensurePending($request, $upload);

        return response()->json(['parts' => $storage->listParts($upload->path, (string) $upload->s3_upload_id)]);
    }

    public function complete(Request $request, Upload $upload, CompleteUpload $completeUpload): JsonResponse
    {
        $this->ensureOwner($request, $upload);

        $data = $request->validate([
            'parts' => ['required', 'array', 'min:1', 'max:10000'],
            'parts.*.PartNumber' => ['required', 'integer', 'between:1,10000'],
            'parts.*.ETag' => ['required', 'string', 'max:200'],
        ]);

        /** @var list<array{PartNumber: int, ETag: string}> $parts */
        $parts = array_map(fn (array $part) => ['PartNumber' => (int) $part['PartNumber'], 'ETag' => (string) $part['ETag']], $data['parts']);

        $upload = $completeUpload->handle($upload, $parts);

        return response()->json(['upload' => $upload->toClientArray()], $upload->status === UploadStatus::Rejected ? 422 : 200);
    }

    public function destroy(Request $request, Upload $upload, MultipartStorage $storage): JsonResponse
    {
        $this->ensureOwner($request, $upload);

        if ($upload->status === UploadStatus::Pending) {
            $storage->abort($upload->path, (string) $upload->s3_upload_id);
            $upload->delete();
        }

        return response()->json(null, 204);
    }

    /**
     * Status for the uploader to poll until processing finishes; includes a signed
     * thumbnail URL once the upload is ready.
     */
    public function show(Request $request, Upload $upload, PrivateMediaUrls $urls): JsonResponse
    {
        $this->ensureOwner($request, $upload);

        return response()->json(['upload' => [
            ...$upload->toClientArray(),
            'thumbUrl' => $urls->url($this->user($request), $upload, 'thumb'),
        ]]);
    }

    private function ensureOwner(Request $request, Upload $upload): void
    {
        // 404, not 403: never confirm that someone else's upload id exists.
        abort_unless($upload->isOwnedBy($request->user()), 404);

        // The verification routes (open after entries close) serve verification files only.
        abort_if($request->routeIs('uploads.verification.*') && ! $upload->isVerification(), 404);
    }

    private function ensurePending(Request $request, Upload $upload): void
    {
        $this->ensureOwner($request, $upload);
        abort_unless($upload->status === UploadStatus::Pending, 409, __('This upload is already finished.'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
