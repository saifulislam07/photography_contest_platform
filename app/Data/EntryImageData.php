<?php

namespace App\Data;

/**
 * One image as submitted by the entry form (list order = series order).
 */
final readonly class EntryImageData
{
    public function __construct(
        public string $uploadId,
        public ?string $title = null,
        public ?string $caption = null,
        public ?string $location = null,
        public ?string $takenAt = null, // Y-m-d
    ) {
        //
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $text = fn (string $key) => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        return new self(
            uploadId: (string) $data['upload_id'],
            title: $text('title'),
            caption: $text('caption'),
            location: $text('location'),
            takenAt: $text('taken_at'),
        );
    }
}
