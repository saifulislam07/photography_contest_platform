<x-mail::message>
@if ($kind === 'notify')
# {{ __('Confirm your notification') }}

{{ __('You asked us to tell you when entries open for :site. Please confirm your email address:', ['site' => $site]) }}
@else
# {{ __('Confirm your subscription') }}

{{ __('Please confirm that you want to receive the :site newsletter:', ['site' => $site]) }}
@endif

<x-mail::button :url="$confirmUrl">
{{ __('Confirm my email') }}
</x-mail::button>

{{ __('If you did not ask for this, you can ignore this email — you will not be added.') }}

{{ $site }}
</x-mail::message>
