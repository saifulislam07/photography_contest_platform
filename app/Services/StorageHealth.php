<?php

namespace App\Services;

use App\Enums\UploadStatus;
use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Storage overview for the admin: which disks the app uses, a write/read/delete
 * probe per disk, and upload totals. Credentials stay in .env and are never shown.
 */
class StorageHealth
{
    /**
     * Disks in use, keyed by disk name, with the role(s) each one plays.
     *
     * @return array<string, list<string>>
     */
    public function roles(): array
    {
        $roles = [];

        foreach ([
            'Photo originals (private)' => config('uploads.disk'),
            'Public photo derivatives' => config('uploads.public_disk'),
            'CMS images, covers, branding' => config('media-library.disk_name'),
        ] as $role => $disk) {
            $roles[(string) $disk][] = $role;
        }

        return $roles;
    }

    /**
     * Non-secret configuration of a disk.
     *
     * @return array<string, string|null>
     */
    public function describe(string $disk): array
    {
        /** @var array<string, mixed> $config */
        $config = config("filesystems.disks.{$disk}", []);

        $driver = $this->string($config['driver'] ?? null);
        // Cloud disks: show missing values so a half-configured bucket is obvious.
        $required = fn (string $key) => $driver === 's3' ? ($this->string($config[$key] ?? null) ?? 'not set') : $this->string($config[$key] ?? null);

        return array_filter([
            'Driver' => $driver ?? 'not configured',
            'Bucket' => $required('bucket'),
            'Endpoint' => $required('endpoint'),
            'Region' => $this->string($config['region'] ?? null),
            'Root' => $this->string($config['root'] ?? null),
            'Public URL' => $this->string($config['url'] ?? null),
            'Access key' => $driver === 's3' ? (filled($config['key'] ?? null) ? 'set' : 'not set') : null,
        ], fn ($value) => $value !== null);
    }

    /**
     * Write, read back and delete a small probe object.
     *
     * @return array{ok: bool, message: string, ms: int}
     */
    public function probe(string $disk): array
    {
        $started = hrtime(true);
        $path = '_healthcheck/'.Str::uuid()->toString().'.txt';
        $body = 'probe '.now()->toIso8601String();

        try {
            $storage = Storage::disk($disk);

            if (! $storage->put($path, $body)) {
                return $this->result(false, 'Could not write the probe file.', $started);
            }

            $read = $storage->get($path);
            $storage->delete($path);

            return $read === $body
                ? $this->result(true, 'Write, read and delete succeeded.', $started)
                : $this->result(false, 'The probe file was written but read back differently.', $started);
        } catch (Throwable $e) {
            return $this->result(false, Str::limit($e->getMessage(), 300), $started);
        }
    }

    /**
     * @return array{total: int, bytes: int, byStatus: array<string, int>}
     */
    public function uploadTotals(): array
    {
        $byStatus = Upload::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $counts = [];
        foreach (UploadStatus::cases() as $status) {
            $counts[$status->value] = $byStatus[$status->value] ?? 0;
        }

        return [
            'total' => array_sum($counts),
            'bytes' => (int) Upload::query()->where('status', UploadStatus::Ready)->sum('declared_size'),
            'byStatus' => $counts,
        ];
    }

    private function string(mixed $value): ?string
    {
        return is_scalar($value) && $value !== '' ? (string) $value : null;
    }

    /**
     * @return array{ok: bool, message: string, ms: int}
     */
    private function result(bool $ok, string $message, int|float $started): array
    {
        return ['ok' => $ok, 'message' => $message, 'ms' => (int) round((hrtime(true) - $started) / 1e6)];
    }
}
