<?php

namespace App\Services\Uploads;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * MultipartStorage on an S3-compatible disk (Cloudflare R2 in production,
 * MinIO locally). Uses the disk's own S3 client and bucket.
 */
class S3MultipartStorage implements MultipartStorage
{
    private S3Client $client;

    private string $bucket;

    public function __construct(string $disk)
    {
        $adapter = Storage::disk($disk);

        if (! $adapter instanceof AwsS3V3Adapter) {
            throw new RuntimeException("Upload disk [{$disk}] must be an S3-compatible disk.");
        }

        $this->client = $adapter->getClient();
        $this->bucket = (string) config("filesystems.disks.{$disk}.bucket");
    }

    public function create(string $key, string $contentType): string
    {
        $result = $this->client->createMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'ContentType' => $contentType,
        ]);

        return (string) $result['UploadId'];
    }

    public function signPart(string $key, string $uploadId, int $partNumber, int $ttlMinutes): string
    {
        $command = $this->client->getCommand('UploadPart', [
            'Bucket' => $this->bucket,
            'Key' => $key,
            'UploadId' => $uploadId,
            'PartNumber' => $partNumber,
        ]);

        return (string) $this->client->createPresignedRequest($command, "+{$ttlMinutes} minutes")->getUri();
    }

    public function listParts(string $key, string $uploadId): array
    {
        $parts = [];
        $marker = null;

        do {
            $result = $this->client->listParts(array_filter([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'UploadId' => $uploadId,
                'PartNumberMarker' => $marker,
            ], fn ($value) => $value !== null));

            foreach ($result['Parts'] ?? [] as $part) {
                $parts[] = ['PartNumber' => (int) $part['PartNumber'], 'ETag' => (string) $part['ETag'], 'Size' => (int) $part['Size']];
            }

            $marker = ($result['IsTruncated'] ?? false) ? $result['NextPartNumberMarker'] : null;
        } while ($marker !== null);

        return $parts;
    }

    public function complete(string $key, string $uploadId, array $parts): void
    {
        usort($parts, fn (array $a, array $b) => $a['PartNumber'] <=> $b['PartNumber']);

        $this->client->completeMultipartUpload([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'UploadId' => $uploadId,
            'MultipartUpload' => ['Parts' => array_map(fn (array $part) => ['PartNumber' => $part['PartNumber'], 'ETag' => $part['ETag']], $parts)],
        ]);
    }

    public function abort(string $key, string $uploadId): void
    {
        try {
            $this->client->abortMultipartUpload(['Bucket' => $this->bucket, 'Key' => $key, 'UploadId' => $uploadId]);
        } catch (S3Exception $e) {
            // Already completed, aborted or expired by the bucket lifecycle rule.
            if ($e->getAwsErrorCode() !== 'NoSuchUpload') {
                throw $e;
            }
        }
    }

    public function size(string $key): ?int
    {
        try {
            return (int) $this->client->headObject(['Bucket' => $this->bucket, 'Key' => $key])['ContentLength'];
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }

            throw $e;
        }
    }

    public function delete(string $key): void
    {
        $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
    }
}
