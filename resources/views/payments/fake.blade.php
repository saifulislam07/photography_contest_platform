<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Test payment · {{ $payment->order->number }}</title>
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-stone p-5 font-sans text-ink antialiased">
    <main class="w-full max-w-md border-t-4 border-amber-500 bg-white p-8 shadow-lg">
        <p class="text-xs font-semibold tracking-widest text-amber-700 uppercase">Test payment gateway — no real money</p>
        <h1 class="mt-3 font-serif text-3xl">Pay {{ $payment->money()->format() }}</h1>
        <p class="mt-2 text-sm text-muted">Order {{ $payment->order->number }} · transaction {{ $payment->gateway_transaction_id }}</p>

        <form method="POST" action="{{ route('payments.fake.decide', $payment->gateway_transaction_id) }}" class="mt-8 space-y-3">
            @csrf
            <button name="decision" value="approve" class="btn w-full bg-green-700 text-white hover:bg-green-800">Approve payment</button>
            <button name="decision" value="decline" class="btn w-full border border-red-300 text-red-700 hover:bg-red-50">Decline (card refused)</button>
            <button name="decision" value="cancel" class="btn w-full text-muted underline">Cancel and go back</button>
        </form>
        <p class="mt-6 text-xs text-muted">Only available when PAYMENTS_FAKE_ENABLED=true in a local environment.</p>
    </main>
</body>
</html>
