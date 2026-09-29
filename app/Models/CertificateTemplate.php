<?php

namespace App\Models;

use App\Enums\CertificateType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The design of one certificate type in an edition: texts, font, colours, an
 * optional background image, element positions (mm from the top) and signatures.
 *
 * @property CertificateType $type
 * @property array<string, int|float> $layout
 * @property list<array{name?: string, title?: string, image_path?: string|null}> $signatures
 */
#[Fillable(['edition_id', 'type', 'heading', 'body', 'orientation', 'font', 'text_color', 'accent_color', 'background_path', 'layout', 'signatures'])]
class CertificateTemplate extends Model
{
    use LogsActivity;

    /** Positions in mm from the top of the page, font sizes in pt, QR size in mm. */
    public const DEFAULT_LAYOUT = [
        'heading_top' => 38,
        'heading_size' => 34,
        'name_top' => 78,
        'name_size' => 30,
        'body_top' => 100,
        'body_size' => 13,
        'signatures_top' => 150,
        'qr_size' => 26,
    ];

    /** Font choice => dompdf font family. */
    public const FONTS = [
        'serif' => 'DejaVu Serif',
        'sans' => 'DejaVu Sans',
        'times' => 'Times',
        'helvetica' => 'Helvetica',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => CertificateType::class, 'layout' => 'array', 'signatures' => 'array'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('certificates')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * The saved template of this type, or an unsaved one with the defaults.
     */
    public static function for(Edition $edition, CertificateType $type): self
    {
        return self::query()->where('edition_id', $edition->id)->where('type', $type)->first()
            ?? new self([
                'edition_id' => $edition->id,
                'type' => $type,
                'heading' => $type->defaultHeading(),
                'body' => $type->defaultBody(),
                'orientation' => 'landscape',
                'font' => 'serif',
                'text_color' => '#1a1a1a',
                'accent_color' => '#9a1b1b',
                'layout' => self::DEFAULT_LAYOUT,
                'signatures' => [],
            ]);
    }

    /**
     * @return array<string, int|float>
     */
    public function positions(): array
    {
        return [...self::DEFAULT_LAYOUT, ...array_map(fn ($v) => (float) $v, (array) $this->layout)];
    }

    public function fontFamily(): string
    {
        return self::FONTS[$this->font] ?? self::FONTS['serif'];
    }
}
