<x-mail::message>
# {{ __('Thank you — payment received') }}

{{ __('We received :total for order :number. Your :count entries are submitted and will go to the jury.', ['total' => $total, 'number' => $order->number, 'count' => $entries]) }}

{{ __('Your invoice is attached.') }}

<x-mail::button :url="$orderUrl">
{{ __('View your order') }}
</x-mail::button>

{{ __('Good luck!') }}<br>
{{ config('app.name') }}
</x-mail::message>
