@php
    /** @var \App\Models\CertificateTemplate $template */
    $landscape = $template->orientation !== 'portrait';
    [$pageW, $pageH] = $landscape ? [297, 210] : [210, 297];
    $font = $template->fontFamily();
    $sigCount = count($signatures);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $heading }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; font-family: "{{ $font }}", serif; color: {{ $template->text_color }}; }
        .page { position: relative; width: {{ $pageW }}mm; height: {{ $pageH }}mm; overflow: hidden; }
        .bg { position: absolute; top: 0; left: 0; width: {{ $pageW }}mm; height: {{ $pageH }}mm; }
        .frame { position: absolute; top: 9mm; left: 9mm; right: 9mm; bottom: 9mm; border: 0.6mm solid {{ $template->accent_color }}; }
        .frame-inner { position: absolute; top: 11.5mm; left: 11.5mm; right: 11.5mm; bottom: 11.5mm; border: 0.2mm solid {{ $template->accent_color }}; }
        .line { position: absolute; left: 25mm; right: 25mm; text-align: center; }
        .eyebrow { font-size: 10pt; letter-spacing: 3pt; text-transform: uppercase; color: {{ $template->accent_color }}; }
        .heading { font-size: {{ $layout['heading_size'] }}pt; line-height: 1.1; }
        .name { font-size: {{ $layout['name_size'] }}pt; line-height: 1.1; }
        .rule { width: 60mm; margin: 3mm auto 0; border-top: 0.3mm solid {{ $template->accent_color }}; }
        .body { font-size: {{ $layout['body_size'] }}pt; line-height: 1.55; left: 40mm; right: 40mm; }
        .signatures { position: absolute; top: {{ $layout['signatures_top'] }}mm; left: {{ $layout['qr_size'] + 28 }}mm; right: {{ $layout['qr_size'] + 28 }}mm; }
        .signature { display: inline-block; width: {{ $sigCount > 0 ? floor(100 / $sigCount) - 2 : 100 }}%; text-align: center; vertical-align: bottom; }
        .signature img { height: 14mm; }
        .signature .sig-line { border-top: 0.2mm solid {{ $template->text_color }}; margin: 1mm 10mm 1.5mm; }
        .signature .sig-name { font-size: 10pt; }
        .signature .sig-title { font-size: 8pt; color: #6b6760; }
        .qr { position: absolute; right: 16mm; bottom: 16mm; text-align: center; font-family: "DejaVu Sans", sans-serif; }
        .qr img { width: {{ $layout['qr_size'] }}mm; height: {{ $layout['qr_size'] }}mm; }
        .qr div { font-size: 6.5pt; color: #6b6760; margin-top: 1mm; }
        @if (! empty($screen))
            html, body { background: #e7e5e4; overflow: hidden; }
            .page { background: #fff; transform-origin: top left; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
            .bg { object-fit: cover; }
        @endif
        .meta { position: absolute; left: 16mm; bottom: 16mm; font-family: "DejaVu Sans", sans-serif; font-size: 7.5pt; color: #6b6760; }
    </style>
</head>
<body>
<div class="page">
    @if ($background)
        <img class="bg" src="{{ $background }}" alt="">
    @else
        <div class="frame"></div>
        <div class="frame-inner"></div>
    @endif

    <div class="line eyebrow" style="top: {{ $layout['heading_top'] - 10 }}mm">{{ $vars['edition'] ?? '' }}</div>
    <div class="line heading" style="top: {{ $layout['heading_top'] }}mm">{{ $heading }}</div>

    <div class="line name" style="top: {{ $layout['name_top'] }}mm">
        {{ $vars['name'] ?? '' }}
        <div class="rule"></div>
    </div>

    <div class="line body" style="top: {{ $layout['body_top'] }}mm">{!! nl2br($body, false) !!}</div>

    @if ($signatures !== [])
        <div class="signatures">
            @foreach ($signatures as $signature)
                <div class="signature">
                    @if ($signature['image'])<img src="{{ $signature['image'] }}" alt="">@else<div style="height: 14mm"></div>@endif
                    <div class="sig-line"></div>
                    <div class="sig-name">{{ $signature['name'] }}</div>
                    <div class="sig-title">{{ $signature['title'] }}</div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="meta">{{ $vars['date'] ?? '' }} · No. {{ $vars['code'] ?? '' }}</div>
    <div class="qr">
        <img src="{{ $qr }}" alt="">
        <div>Verify: {{ preg_replace('#^https?://#', '', $verifyUrl) }}</div>
    </div>
</div>
@if (! empty($screen))
    <script @nonce>
        // Fit the A4 page into the preview frame.
        const fit = () => { const page = document.querySelector('.page'); page.style.transform = `scale(${innerWidth / page.offsetWidth})`; };
        addEventListener('resize', fit); fit();
    </script>
@endif
</body>
</html>
