<?php

namespace App\Services\Uploads;

/**
 * In-memory MultipartStorage for tests (and local work without a bucket).
 * Tests simulate the browser with uploadPart() and inspect the recorded state.
 */
class FakeMultipartStorage implements MultipartStorage
{
    /** @var array<string, array{key: string, contentType: string, parts: array<int, array{PartNumber: int, ETag: string, Size: int}>}> uploadId => upload */
    public array $uploads = [];

    /** @var array<string, int> key => size */
    public array $objects = [];

    /** @var list<string> */
    public array $aborted = [];

    /** @var list<string> */
    public array $deleted = [];

    private int $sequence = 0;

    public function create(string $key, string $contentType): string
    {
        $id = 'fake-mpu-'.(++$this->sequence);
        $this->uploads[$id] = ['key' => $key, 'contentType' => $contentType, 'parts' => []];

        return $id;
    }

    public function signPart(string $key, string $uploadId, int $partNumber, int $ttlMinutes): string
    {
        return "https://fake-bucket.test/{$key}?uploadId={$uploadId}&partNumber={$partNumber}&expires={$ttlMinutes}m";
    }

    /**
     * Simulate the browser PUTting a part to the presigned URL.
     */
    public function uploadPart(string $uploadId, int $partNumber, int $size): string
    {
        $etag = '"etag-'.$partNumber.'"';
        $this->uploads[$uploadId]['parts'][$partNumber] = ['PartNumber' => $partNumber, 'ETag' => $etag, 'Size' => $size];

        return $etag;
    }

    public function listParts(string $key, string $uploadId): array
    {
        return array_values($this->uploads[$uploadId]['parts'] ?? []);
    }

    public function complete(string $key, string $uploadId, array $parts): void
    {
        $stored = $this->uploads[$uploadId]['parts'] ?? [];
        $size = 0;

        foreach ($parts as $part) {
            $size += $stored[$part['PartNumber']]['Size'] ?? 0;
        }

        $this->objects[$key] = $size;
        unset($this->uploads[$uploadId]);
    }

    public function abort(string $key, string $uploadId): void
    {
        $this->aborted[] = $uploadId;
        unset($this->uploads[$uploadId]);
    }

    public function size(string $key): ?int
    {
        return $this->objects[$key] ?? null;
    }

    public function delete(string $key): void
    {
        $this->deleted[] = $key;
        unset($this->objects[$key]);
    }
}
