<?php

namespace App\Http\Controllers;

use App\Models\Certificate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public /verify/{code}: anyone holding a certificate (or its QR code) can
 * confirm it is genuine. Shows only what is printed on the certificate.
 */
class CertificateVerificationController extends Controller
{
    public function __invoke(string $code): Response
    {
        $certificate = Certificate::query()->where('code', strtoupper($code))
            ->whereHas('edition', fn ($q) => $q->whereNotNull('results_published_at'))
            ->with(['edition:id,name,timezone', 'entry:id,category_id', 'entry.category:id,name'])
            ->first();

        abort_if($certificate === null, 404);

        seo()->title(__('Certificate :code', ['code' => $certificate->code]))->noindex();

        return Inertia::render('Public/VerifyCertificate', [
            'certificate' => [
                'code' => $certificate->code,
                'valid' => $certificate->revoked_at === null,
                'type' => __($certificate->type->label()),
                'name' => $certificate->recipient_name,
                'edition' => $certificate->edition->name,
                'entryTitle' => $certificate->entry_title,
                'category' => (string) $certificate->entry->category->name,
                'award' => $certificate->award_title,
                'issuedAt' => $certificate->edition->toLocal($certificate->issued_at)->format('j F Y'),
            ],
        ]);
    }
}
