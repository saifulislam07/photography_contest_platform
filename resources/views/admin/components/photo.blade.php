{{--
    A clickable image: opens the admin photo viewer (large preview + EXIF beside it).
    `photo` comes from App\Services\Entries\AdminPhotos::for(); `caption` is shown above the EXIF.
    Put it outside links — it is a button.
--}}
@props(['photo' => null, 'caption' => null, 'src' => null, 'imgClass' => 'size-full object-cover'])

@php($thumb = $src ?? ($photo['thumb'] ?? null))

@if ($photo && ($photo['preview'] ?? null))
    <button type="button"
            {{ $attributes->class('group relative block overflow-hidden bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent') }}
            data-photo="{{ json_encode(['src' => $photo['preview'], 'caption' => (string) $caption, 'exif' => $photo['exif'] ?? []]) }}"
            aria-label="View {{ $caption ?: 'image' }} with EXIF">
        @if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy" class="{{ $imgClass }} transition group-hover:opacity-90">@endif
        <span class="pointer-events-none absolute right-1 bottom-1 hidden rounded bg-black/60 px-1 text-[9px] font-semibold tracking-wide text-white group-hover:block">EXIF</span>
    </button>
@else
    <span {{ $attributes->class('block overflow-hidden bg-gray-100') }}>
        @if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy" class="{{ $imgClass }}">@endif
    </span>
@endif
