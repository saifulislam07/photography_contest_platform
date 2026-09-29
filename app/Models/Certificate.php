<?php

namespace App\Models;

use App\Enums\CertificateType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An issued certificate. The code is printed as a QR code linking to the public
 * /verify/{code} page, which shows the snapshot kept here.
 *
 * @property CertificateType $type
 * @property Carbon $issued_at
 * @property Carbon|null $revoked_at
 */
#[Fillable(['entry_id', 'edition_id', 'user_id', 'type', 'code', 'recipient_name', 'entry_title', 'award_title', 'disk', 'pdf_path', 'issued_at', 'revoked_at'])]
class Certificate extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['type' => CertificateType::class, 'issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A short, unambiguous random code (no 0/O, 1/I/L).
     */
    public static function newCode(): string
    {
        do {
            $code = collect(range(1, 10))->map(fn () => Str::of('ABCDEFGHJKMNPQRSTUVWXYZ23456789')->charAt(random_int(0, 30)))->implode('');
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    public function verifyUrl(): string
    {
        return route('certificates.verify', $this->code);
    }

    public function filename(): string
    {
        return 'certificate-'.$this->code.'.pdf';
    }
}
