<?php

namespace App\Services\Results;

use App\Models\CertificateTemplate;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Renders a certificate PDF from its template: texts with {{variables}}, the
 * background and signature images (inlined), and a QR code of the public
 * verification URL.
 */
class CertificateRenderer
{
    /** Variables the heading and body may use. */
    public const VARIABLES = ['name', 'entry_title', 'category', 'award', 'edition', 'date', 'code'];

    /**
     * @param  array<string, string>  $vars  see VARIABLES
     */
    public function render(CertificateTemplate $template, array $vars, string $verifyUrl): string
    {
        return Pdf::loadView('pdf.certificate', $this->viewData($template, $vars, $verifyUrl))
            ->setPaper('a4', $template->orientation === 'portrait' ? 'portrait' : 'landscape')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }

    /**
     * The same page as HTML, for an in-browser preview (not every browser shows PDFs in a frame).
     *
     * @param  array<string, string>  $vars  see VARIABLES
     */
    public function html(CertificateTemplate $template, array $vars, string $verifyUrl): string
    {
        return view('pdf.certificate', [...$this->viewData($template, $vars, $verifyUrl), 'screen' => true])->render();
    }

    /**
     * @param  array<string, string>  $vars
     * @return array<string, mixed>
     */
    private function viewData(CertificateTemplate $template, array $vars, string $verifyUrl): array
    {
        return [
            'template' => $template,
            'layout' => $template->positions(),
            // Plain text: the view escapes it.
            'heading' => preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn (array $m) => $vars[$m[1]] ?? '', $template->heading),
            // The body is escaped first, then the (escaped) variables go in.
            'body' => preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', fn (array $m) => '<strong>'.e($vars[$m[1]] ?? '').'</strong>', e($template->body)),
            'vars' => $vars,
            'background' => $this->inline($template->background_path),
            'signatures' => collect((array) $template->signatures)->map(fn (array $s) => [
                'name' => (string) ($s['name'] ?? ''),
                'title' => (string) ($s['title'] ?? ''),
                'image' => $this->inline($s['image_path'] ?? null),
            ])->filter(fn (array $s) => $s['name'] !== '' || $s['image'] !== null)->values()->all(),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($this->qr($verifyUrl)),
            'verifyUrl' => $verifyUrl,
        ];
    }

    public function qr(string $url): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(300, 1), new SvgImageBackEnd)))->writeString($url);
    }

    /**
     * An image on the public disk as a data URI (dompdf never fetches remote files).
     */
    private function inline(?string $path): ?string
    {
        $disk = Storage::disk('public');

        if (blank($path) || ! $disk->exists((string) $path)) {
            return null;
        }

        $mime = match (strtolower(pathinfo((string) $path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return "data:{$mime};base64,".base64_encode((string) $disk->get((string) $path));
    }
}
