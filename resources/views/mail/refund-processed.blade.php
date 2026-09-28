<x-mail::message>
# {{ __('Refund processed') }}

{{ __('We refunded :amount for order :number. Depending on your bank or wallet it can take a few days to appear.', ['amount' => $amount, 'number' => $order->number]) }}

{{ __('The credit note is attached.') }}

<x-mail::button :url="$orderUrl">
{{ __('View your order') }}
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
