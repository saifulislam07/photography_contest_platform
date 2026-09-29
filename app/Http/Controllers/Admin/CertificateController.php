<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CertificateType;
use App\Http\Controllers\Controller;
use App\Jobs\IssueCertificates;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Edition;
use App\Services\Results\CertificateRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Results → Certificates: one design per type (with a PDF preview),
 * bulk generation after publishing, and the issued certificates.
 */
class CertificateController extends Controller
{
    public function index(Request $request, Edition $edition): View
    {
        $type = CertificateType::tryFrom((string) $request->query('type'));

        return view('admin::results.certificates', [
            'edition' => $edition,
            'types' => CertificateType::cases(),
            'designed' => CertificateTemplate::query()->where('edition_id', $edition->id)->get()->keyBy(fn (CertificateTemplate $t) => $t->type->value),
            'issued' => Certificate::query()->where('edition_id', $edition->id)->whereNull('revoked_at')->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'certificates' => Certificate::query()->where('edition_id', $edition->id)->with('entry:id,code')
                ->when($type, fn ($q, $t) => $q->where('type', $t))->latest('id')->paginate(30)->withQueryString(),
            'type' => $type,
        ]);
    }

    public function edit(Edition $edition, string $type): View
    {
        $certificateType = CertificateType::tryFrom($type) ?? abort(404);

        return view('admin::results.certificate-template', [
            'edition' => $edition,
            'template' => CertificateTemplate::for($edition, $certificateType),
            'fonts' => array_keys(CertificateTemplate::FONTS),
            'variables' => CertificateRenderer::VARIABLES,
        ]);
    }

    public function update(Request $request, Edition $edition, string $type): RedirectResponse
    {
        $certificateType = CertificateType::tryFrom($type) ?? abort(404);

        $data = $request->validate([
            'heading' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:1000'],
            'orientation' => ['required', Rule::in(['landscape', 'portrait'])],
            'font' => ['required', Rule::in(array_keys(CertificateTemplate::FONTS))],
            'text_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'background' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'remove_background' => ['nullable', 'boolean'],
            'layout' => ['required', 'array'],
            'layout.*' => ['numeric', 'min:4', 'max:280'],
            'signatures' => ['nullable', 'array', 'max:3'],
            'signatures.*.name' => ['nullable', 'string', 'max:80'],
            'signatures.*.title' => ['nullable', 'string', 'max:120'],
            'signatures.*.image' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'signatures.*.remove_image' => ['nullable', 'boolean'],
        ]);

        $template = CertificateTemplate::for($edition, $certificateType);
        $disk = Storage::disk('public');
        $dir = "certificates/templates/{$edition->id}";

        if ($request->boolean('remove_background') && $template->background_path) {
            $disk->delete($template->background_path);
            $template->background_path = null;
        }

        if ($file = $request->file('background')) {
            $template->background_path && $disk->delete($template->background_path);
            $template->background_path = $file->store($dir, 'public') ?: null;
        }

        $old = (array) $template->signatures;
        $signatures = [];

        foreach (array_values((array) ($data['signatures'] ?? [])) as $i => $row) {
            $image = $old[$i]['image_path'] ?? null;

            if (! empty($row['remove_image']) && $image) {
                $disk->delete($image);
                $image = null;
            }

            if ($upload = $request->file("signatures.{$i}.image")) {
                $image && $disk->delete($image);
                $image = $upload->store($dir, 'public') ?: null;
            }

            if (filled($row['name'] ?? null) || $image) {
                $signatures[] = ['name' => (string) ($row['name'] ?? ''), 'title' => (string) ($row['title'] ?? ''), 'image_path' => $image];
            }
        }

        $template->fill([
            'heading' => $data['heading'],
            'body' => $data['body'],
            'orientation' => $data['orientation'],
            'font' => $data['font'],
            'text_color' => strtolower($data['text_color']),
            'accent_color' => strtolower($data['accent_color']),
            'layout' => array_intersect_key(array_map('floatval', $data['layout']), CertificateTemplate::DEFAULT_LAYOUT),
            'signatures' => $signatures,
        ])->save();

        return back()->with('status', "{$certificateType->label()} certificate saved. Certificates issued earlier keep their old design until you regenerate them.");
    }

    /**
     * The saved design filled with sample data.
     */
    public function preview(Request $request, Edition $edition, string $type, CertificateRenderer $renderer): Response
    {
        $certificateType = CertificateType::tryFrom($type) ?? abort(404);
        $args = [CertificateTemplate::for($edition, $certificateType), [
            'name' => 'Ayesha Rahman',
            'entry_title' => 'Monsoon Market',
            'category' => 'Street',
            'award' => 'Street — First Prize',
            'edition' => $edition->name,
            'date' => now($edition->timezone)->format('j F Y'),
            'code' => 'PREVIEW000',
        ], route('certificates.verify', 'PREVIEW000')];

        if ($request->query('as') === 'html') {
            return response($renderer->html(...$args), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        return response($renderer->render(...$args), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="preview.pdf"']);
    }

    /**
     * (Re)generate every certificate — e.g. after changing a design.
     */
    public function generate(Edition $edition): RedirectResponse
    {
        abort_unless($edition->resultsArePublished(), 409, 'Certificates are issued after the results are published.');

        IssueCertificates::dispatch($edition);

        activity('certificates')->causedBy(request()->user())->performedOn($edition)->event('certificates_generated')->log('Certificates (re)generation started');

        return back()->with('status', 'Generating certificates in the background.');
    }

    public function download(Edition $edition, Certificate $certificate): StreamedResponse
    {
        abort_unless($certificate->pdf_path && Storage::disk($certificate->disk)->exists($certificate->pdf_path), 404);

        return Storage::disk($certificate->disk)->download($certificate->pdf_path, $certificate->filename());
    }
}
