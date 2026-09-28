@props(['url'])
@php($logo = app(\App\Settings\BrandingSettings::class)->logoUrl())
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; color: {{ app(\App\Settings\BrandingSettings::class)->ink_color }}; font-family: Georgia, 'Times New Roman', serif; font-size: 22px; font-weight: normal;">
@if ($logo)
<img src="{{ $logo }}" class="logo" alt="{{ trim(strip_tags($slot)) }}" style="height: 40px; width: auto; max-height: 40px;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
