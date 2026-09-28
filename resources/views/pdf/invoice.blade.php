@php
    /** @var \App\Models\Invoice $invoice */
    $money = fn (int $amount) => (new \App\Data\Money($amount, $invoice->currency))->format();
    $title = $isCreditNote ? 'Credit note' : 'Invoice';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} {{ $invoice->number }}</title>
    <style>
        @page { margin: 36px 42px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        .muted { color: #6b6760; }
        .row { width: 100%; }
        .col { display: inline-block; vertical-align: top; width: 49%; }
        .right { text-align: right; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th { text-align: left; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; color: #6b6760; border-bottom: 1px solid #1a1a1a; padding: 6px 4px; }
        td { border-bottom: 1px solid #e4e0d8; padding: 7px 4px; }
        .num { text-align: right; white-space: nowrap; }
        .total td { border-bottom: none; font-weight: bold; font-size: 13px; padding-top: 12px; }
        .badge { display: inline-block; padding: 2px 6px; background: #f1efea; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 9px; color: #6b6760; border-top: 1px solid #e4e0d8; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="row">
        <div class="col">
            <h1>{{ $title }}</h1>
            <div class="muted">No. <strong style="color:#1a1a1a">{{ $invoice->number }}</strong></div>
            <div class="muted">Issued {{ $invoice->issued_at->format('j F Y') }}</div>
            @if ($isCreditNote)
                <div class="muted">For order {{ $order->number }}</div>
            @endif
        </div>
        <div class="col right">
            <strong>{{ $billing->organizer_name }}</strong><br>
            {!! nl2br(e($billing->organizer_address)) !!}<br>
            {{ $billing->organizer_email }}
            @if ($billing->tax_id)
                <br>Tax ID: {{ $billing->tax_id }}
            @endif
        </div>
    </div>

    <div class="row" style="margin-top: 28px;">
        <div class="col">
            <div class="muted">Billed to</div>
            <strong>{{ $order->user->name }}</strong><br>
            {{ $order->user->email }}<br>
            {{ $order->user->country }}
        </div>
        <div class="col right">
            <div class="muted">Order</div>
            <strong>{{ $order->number }}</strong><br>
            {{ $siteName }}<br>
            <span class="badge">{{ $isCreditNote ? 'Refunded' : 'Paid' }}</span>
        </div>
    </div>

    @if ($isCreditNote)
        <table>
            <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
            <tbody>
                <tr>
                    <td>Refund for order {{ $order->number }}@if ($invoice->refund?->reason) — {{ $invoice->refund->reason }}@endif</td>
                    <td class="num">−{{ $money($invoice->amount) }}</td>
                </tr>
                <tr class="total"><td>Total refunded</td><td class="num">−{{ $money($invoice->amount) }}</td></tr>
            </tbody>
        </table>
    @else
        <table>
            <thead><tr><th>Entry</th><th>Category</th><th class="num">Amount</th></tr></thead>
            <tbody>
                @foreach ($order->items as $item)
                    <tr>
                        <td>{{ $item->entry?->title ?: 'Untitled' }} <span class="muted">({{ $item->entry?->code }})</span></td>
                        <td>{{ $item->entry?->category?->name }}</td>
                        <td class="num">{{ $money($item->amount) }}</td>
                    </tr>
                @endforeach
                <tr><td colspan="2" class="right">Subtotal</td><td class="num">{{ $money($order->subtotal) }}</td></tr>
                @foreach ($order->price_snapshot['discounts'] ?? [] as $discount)
                    <tr><td colspan="2" class="right">{{ $discount['label'] }}</td><td class="num">−{{ $discount['amount']['formatted'] }}</td></tr>
                @endforeach
                <tr class="total"><td colspan="2" class="right">Total paid</td><td class="num">{{ $money($order->total) }}</td></tr>
            </tbody>
        </table>
    @endif

    <p style="margin-top: 24px;" class="muted">
        Payment method: {{ $paymentMethod }}@if ($transaction) · transaction {{ $transaction }}@endif<br>
        Currency: {{ $invoice->currency }}
    </p>

    <div class="footer">{{ $billing->invoice_footer }}</div>
</body>
</html>
