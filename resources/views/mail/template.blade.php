{{-- Layout for every TemplateMailable. Blocks come from TemplateRenderer: their text is
     already escaped, so it is printed raw here. Keep lines unindented (Markdown). --}}
@php($site = app(\App\Settings\GeneralSettings::class)->site_name)
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="url('/')">
{{ $site }}
</x-mail::header>
</x-slot:header>

@foreach ($blocks as $block)
@if ($block['type'] === 'button')
<x-mail::button :url="$block['url']">
{{ $block['label'] }}
</x-mail::button>
@elseif ($block['type'] === 'panel')
<x-mail::panel>
{!! $block['text'] !!}
</x-mail::panel>
@else
{!! $block['text'] !!}
@endif

@endforeach
@if (! empty($sponsors))
<p style="margin-top:28px;text-align:center;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:#8a8680;">{{ __('With the support of') }}</p>
<p style="text-align:center;">
@foreach ($sponsors as $sponsor)
<a href="{{ $sponsor['url'] }}" style="display:inline-block;margin:6px 12px;color:#6b6760;text-decoration:none;">@if ($sponsor['logo'])<img src="{{ $sponsor['logo'] }}" alt="{{ $sponsor['name'] }}" height="28" style="height:28px;width:auto;border:0;">@else{{ $sponsor['name'] }}@endif</a>
@endforeach
</p>
@endif
@if ($unsubscribeUrl)
<x-slot:subcopy>
<x-mail::subcopy>
{{ __('You receive this because :category emails are on for your address.', ['category' => mb_strtolower($categoryLabel)]) }} [{{ __('Unsubscribe') }}]({{ $unsubscribeUrl }})
</x-mail::subcopy>
</x-slot:subcopy>
@endif

<x-slot:footer>
<x-mail::footer>
© {{ date('Y') }} {{ $site }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
