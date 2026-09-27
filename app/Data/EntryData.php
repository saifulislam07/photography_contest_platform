<?php

namespace App\Data;

use App\Enums\AiDeclaration;
use App\Models\Entry;
use App\Models\EntryImage;

/**
 * An entry as the photographer edits it (before rules and persistence).
 */
final readonly class EntryData
{
    /**
     * @param  list<EntryImageData>  $images  in series order
     */
    public function __construct(
        public ?string $title,
        public ?string $statement,
        public AiDeclaration $aiDeclaration,
        public bool $editingDeclarationAccepted,
        public array $images,
    ) {
        //
    }

    /**
     * @param  array<string, mixed>  $data  validated request input
     */
    public static function fromArray(array $data): self
    {
        /** @var list<array<string, mixed>> $images */
        $images = array_values($data['images'] ?? []);

        return new self(
            title: filled($data['title'] ?? null) ? trim((string) $data['title']) : null,
            statement: filled($data['statement'] ?? null) ? trim((string) $data['statement']) : null,
            aiDeclaration: AiDeclaration::from((string) ($data['ai_declaration'] ?? AiDeclaration::None->value)),
            editingDeclarationAccepted: (bool) ($data['editing_declaration_accepted'] ?? false),
            images: array_map(fn (array $image) => EntryImageData::fromArray($image), $images),
        );
    }

    public static function fromEntry(Entry $entry): self
    {
        return new self(
            title: $entry->title,
            statement: $entry->statement,
            aiDeclaration: $entry->ai_declaration,
            editingDeclarationAccepted: $entry->editing_declaration_accepted,
            images: $entry->images->map(fn (EntryImage $image) => new EntryImageData(
                uploadId: $image->upload_id,
                title: $image->title,
                caption: $image->caption,
                location: $image->location,
                takenAt: $image->taken_at?->toDateString(),
            ))->values()->all(),
        );
    }

    /**
     * @return list<string>
     */
    public function uploadIds(): array
    {
        return array_map(fn (EntryImageData $image) => $image->uploadId, $this->images);
    }
}
