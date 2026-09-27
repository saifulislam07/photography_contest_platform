<?php

namespace App\Services\Uploads;

/**
 * The S3 multipart operations the upload API needs. Bound to S3MultipartStorage;
 * tests swap in a fake so no real bucket is needed.
 */
interface MultipartStorage
{
    /**
     * Start a multipart upload and return its UploadId.
     */
    public function create(string $key, string $contentType): string;

    /**
     * Presigned PUT URL for one part.
     */
    public function signPart(string $key, string $uploadId, int $partNumber, int $ttlMinutes): string;

    /**
     * Parts already uploaded (for resuming).
     *
     * @return list<array{PartNumber: int, ETag: string, Size: int}>
     */
    public function listParts(string $key, string $uploadId): array;

    /**
     * @param  list<array{PartNumber: int, ETag: string}>  $parts
     */
    public function complete(string $key, string $uploadId, array $parts): void;

    public function abort(string $key, string $uploadId): void;

    /**
     * Size in bytes of a stored object, or null when it does not exist.
     */
    public function size(string $key): ?int;

    public function delete(string $key): void;
}
