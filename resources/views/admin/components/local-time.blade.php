{{-- Renders a UTC moment in the viewer's browser timezone (filled in by the script in the admin layout). --}}
@props(['at'])

<time datetime="{{ $at->copy()->utc()->toIso8601ZuluString() }}" data-local-time {{ $attributes->class('text-gray-500') }}>
    {{ $at->copy()->utc()->format('Y-m-d H:i') }} UTC
</time>
