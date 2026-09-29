<?php

namespace App\Actions\Results;

use App\Enums\CertificateType;
use App\Models\Award;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Entry;
use App\Services\Results\CertificateRenderer;
use Illuminate\Support\Facades\Storage;

/**
 * Issues (or re-renders) the certificate of one type for an entry: keeps the
 * code, refreshes the snapshot, renders the PDF with the edition's template.
 * Only after the results are published.
 */
class IssueCertificate
{
    public function __construct(private readonly CertificateRenderer $renderer)
    {
        //
    }

    public function handle(Entry $entry, CertificateType $type): ?Certificate
    {
        $entry->loadMissing(['edition', 'user.profile', 'category', 'awards.prize']);
        $edition = $entry->edition;

        if (! $edition->resultsArePublished()) {
            return null;
        }

        $certificate = Certificate::query()->firstOrNew(['entry_id' => $entry->id, 'type' => $type]);
        $certificate->code ??= Certificate::newCode();
        $issuedAt = $certificate->issued_at ?? now();

        $certificate->fill([
            'edition_id' => $edition->id,
            'user_id' => $entry->user_id,
            'recipient_name' => $entry->user->profile?->display_name ?: $entry->user->name,
            'entry_title' => $entry->title ?: __('Untitled'),
            'award_title' => $entry->awards->isNotEmpty() ? $entry->awards->map(fn (Award $a) => $a->title())->implode(', ') : null,
            'disk' => 'local',
            'issued_at' => $issuedAt,
            'revoked_at' => null,
        ]);

        $pdf = $this->renderer->render(CertificateTemplate::for($edition, $type), [
            'name' => $certificate->recipient_name,
            'entry_title' => (string) $certificate->entry_title,
            'category' => (string) $entry->category->name,
            'award' => (string) $certificate->award_title,
            'edition' => $edition->name,
            'date' => $edition->toLocal($issuedAt)->format('j F Y'),
            'code' => $certificate->code,
        ], route('certificates.verify', $certificate->code));

        $path = "certificates/{$edition->year}/{$certificate->code}.pdf";
        Storage::disk($certificate->disk)->put($path, $pdf);
        $certificate->pdf_path = $path;
        $certificate->save();

        return $certificate;
    }
}
