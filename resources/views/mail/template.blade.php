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
