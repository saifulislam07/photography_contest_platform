<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The entrant's certificates (issued after publishing) and their PDFs.
 */
class CertificateController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        seo()->title(__('Certificates'))->noindex();

        return Inertia::render('User/Certificates', [
            'certificates' => Certificate::query()->where('user_id', $user->id)->whereNull('revoked_at')->whereNotNull('pdf_path')
                ->whereHas('edition', fn ($q) => $q->whereNotNull('results_published_at'))
                ->with(['edition:id,name,timezone', 'entry:id,code,category_id', 'entry.category:id,name'])
                ->latest('issued_at')->get()
                ->map(fn (Certificate $certificate) => [
                    'id' => $certificate->id,
                    'type' => $certificate->type->value,
                    'typeLabel' => __($certificate->type->label()),
                    'edition' => $certificate->edition->name,
                    'entryCode' => $certificate->entry->code,
                    'entryTitle' => $certificate->entry_title,
                    'category' => (string) $certificate->entry->category->name,
                    'award' => $certificate->award_title,
                    'issuedAt' => $certificate->issued_at->toIso8601ZuluString(),
                    'code' => $certificate->code,
                    'download' => route('account.certificates.download', $certificate),
                    'verify' => $certificate->verifyUrl(),
                ]),
        ]);
    }

    public function download(Request $request, Certificate $certificate): StreamedResponse
    {
        abort_unless($certificate->user_id === $request->user()?->id && $certificate->revoked_at === null, 404);
        abort_unless($certificate->edition->resultsArePublished(), 404);
        abort_unless($certificate->pdf_path && Storage::disk($certificate->disk)->exists($certificate->pdf_path), 404);

        return Storage::disk($certificate->disk)->download($certificate->pdf_path, $certificate->filename());
    }
}
