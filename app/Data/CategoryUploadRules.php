<?php

namespace App\Data;

use App\Enums\CategoryType;
use App\Enums\ColorMode;
use App\Models\Category;

/**
 * The technical rules an upload must satisfy for a category. Built from a
 * Category and used by the upload pipeline (Phase 8A declared checks,
 * Phase 8B real-file checks) and the browser pre-check.
 */
final readonly class CategoryUploadRules
{
    /**
     * @param  list<string>  $allowedMimes
     */
    public function __construct(
        public CategoryType $type,
        public array $allowedMimes,
        public int $minLongEdgePx,
        public ?int $maxLongEdgePx,
        public int $maxFileMb,
        public ColorMode $colorMode,
        public int $maxEntriesPerUser,
        public ?int $seriesMinImages = null,
        public ?int $seriesMaxImages = null,
        public bool $allowsAiAssisted = false,
    ) {
        //
    }

    public static function fromCategory(Category $category): self
    {
        return new self(
            type: $category->type,
            allowedMimes: $category->allowed_mimes,
            minLongEdgePx: $category->min_long_edge_px,
            maxLongEdgePx: $category->max_long_edge_px,
            maxFileMb: $category->max_file_mb,
            colorMode: $category->color_mode,
            maxEntriesPerUser: $category->max_entries_per_user,
            seriesMinImages: $category->series_min_images,
            seriesMaxImages: $category->series_max_images,
            allowsAiAssisted: $category->allows_ai_assisted,
        );
    }

    public function maxFileBytes(): int
    {
        return $this->maxFileMb * 1024 * 1024;
    }

    public function allowsMime(string $mime): bool
    {
        return in_array(strtolower($mime), $this->allowedMimes, true);
    }

    public function allowsFileSize(int $bytes): bool
    {
        return $bytes > 0 && $bytes <= $this->maxFileBytes();
    }

    public function allowsDimensions(int $width, int $height): bool
    {
        return $this->dimensionErrors($width, $height) === [];
    }

    /**
     * Minimum images per entry (1 for single-image categories).
     */
    public function minImages(): int
    {
        return $this->type === CategoryType::Series ? (int) $this->seriesMinImages : 1;
    }

    /**
     * Maximum images per entry (1 for single-image categories).
     */
    public function maxImages(): int
    {
        return $this->type === CategoryType::Series ? (int) $this->seriesMaxImages : 1;
    }

    public function allowsImageCount(int $count): bool
    {
        return $count >= $this->minImages() && $count <= $this->maxImages();
    }

    /**
     * Checks on what the browser declares before uploading.
     *
     * @return list<string> human-readable problems (empty = OK)
     */
    public function declaredFileErrors(string $mime, int $bytes): array
    {
        $errors = [];

        if (! $this->allowsMime($mime)) {
            $errors[] = 'This file type is not accepted. Allowed: '.implode(', ', $this->allowedExtensions()).'.';
        }

        if ($bytes <= 0) {
            $errors[] = 'The file is empty.';
        } elseif (! $this->allowsFileSize($bytes)) {
            $errors[] = "The file is larger than the {$this->maxFileMb} MB limit.";
        }

        return $errors;
    }

    /**
     * @return list<string> human-readable problems (empty = OK)
     */
    public function dimensionErrors(int $width, int $height): array
    {
        $longEdge = max($width, $height);
        $errors = [];

        if ($longEdge < $this->minLongEdgePx) {
            $errors[] = "The long edge is {$longEdge}px; it must be at least {$this->minLongEdgePx}px.";
        }

        if ($this->maxLongEdgePx !== null && $longEdge > $this->maxLongEdgePx) {
            $errors[] = "The long edge is {$longEdge}px; it must be at most {$this->maxLongEdgePx}px.";
        }

        return $errors;
    }

    /**
     * @return list<string> e.g. ['JPEG', 'PNG'] (derived from the MIME subtype; no config needed)
     */
    public function allowedExtensions(): array
    {
        return array_map(fn (string $mime) => strtoupper(substr($mime, (int) strrpos($mime, '/') + 1)), $this->allowedMimes);
    }

    /**
     * Shape for the browser pre-check in <PhotoUploader> (Phase 8A).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'allowedMimes' => $this->allowedMimes,
            'minLongEdgePx' => $this->minLongEdgePx,
            'maxLongEdgePx' => $this->maxLongEdgePx,
            'maxFileBytes' => $this->maxFileBytes(),
            'colorMode' => $this->colorMode->value,
            'minImages' => $this->minImages(),
            'maxImages' => $this->maxImages(),
            'maxEntriesPerUser' => $this->maxEntriesPerUser,
            'allowsAiAssisted' => $this->allowsAiAssisted,
        ];
    }
}
