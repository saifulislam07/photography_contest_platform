<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>Redirecting to payment…</title>
</head>
<body style="font-family: system-ui, sans-serif; text-align: center; padding: 4rem 1rem;">
    <p>Taking you to the payment page…</p>
    <form id="gateway" method="POST" action="{{ $url }}">
        @foreach ($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <noscript><button type="submit">Continue to payment</button></noscript>
    </form>
    <script @nonce>document.getElementById('gateway').submit();</script>
</body>
</html>
