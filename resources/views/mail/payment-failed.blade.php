<x-mail::message>
# {{ __('Your payment did not go through') }}

{{ __('The payment of :total was not completed, so no money was taken. Your entries are safe in your cart.', ['total' => $total]) }}

<x-mail::button :url="$retryUrl">
{{ __('Try again') }}
</x-mail::button>

{{ __('If this keeps happening, try another payment method or contact us.') }}<br>
{{ config('app.name') }}
</x-mail::message>
