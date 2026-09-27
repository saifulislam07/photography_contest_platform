<?php

namespace Database\Factories;

use App\Enums\UploadStatus;
use App\Models\Edition;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Upload>
 */
class UploadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'id' => $uuid,
            'user_id' => User::factory(),
            'edition_id' => Edition::factory(),
            'category_id' => null,
            'disk' => 's3_private',
            'path' => "originals/2030/1/{$uuid}.jpg",
            'original_name' => 'photo.jpg',
            'declared_mime' => 'image/jpeg',
            'declared_size' => 5_000_000,
        ];
    }

    public function status(UploadStatus $status): static
    {
        return $this->afterMaking(fn (Upload $upload) => $upload->status = $status);
    }

    public function pending(string $s3UploadId = 'mpu-1'): static
    {
        return $this->afterMaking(function (Upload $upload) use ($s3UploadId) {
            $upload->status = UploadStatus::Pending;
            $upload->s3_upload_id = $s3UploadId;
        });
    }
}
