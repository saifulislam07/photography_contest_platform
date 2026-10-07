@php
    $t = $report['totals'];
    $sponsor = $report['sponsor'];
    $edition = $report['edition'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $sponsor->name }} — {{ $edition->name }}</title>
    <style>
        @page { margin: 34px 40px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #1a1a1a; }
        h1 { font-size: 20px; margin: 0; }
        h2 { font-size: 12px; margin: 22px 0 8px; text-transform: uppercase; letter-spacing: 1px; color: #6b6760; }
        .muted { color: #6b6760; }
        .kpis { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 18px -8px 0; }
        .kpis td { background: #f5f3ef; padding: 12px; width: 33%; }
        .kpis .n { font-size: 20px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { text-align: left; font-size: 9px; letter-spacing: 1px; text-transform: uppercase; color: #6b6760; border-bottom: 1px solid #1a1a1a; padding: 5px 4px; }
        table.data td { border-bottom: 1px solid #e4e0d8; padding: 5px 4px; }
        .num { text-align: right; }
        .bars { height: 90px; width: 100%; border-bottom: 1px solid #c9c4ba; }
        .bar { display: inline-block; vertical-align: bottom; width: 2.9%; margin-right: 0.4%; background: #9a1b1b; }
        .footer { position: fixed; bottom: -8px; left: 0; right: 0; font-size: 8.5px; color: #6b6760; }
    </style>
</head>
<body>
    <table style="width:100%"><tr>
        <td>
            <h1>{{ $sponsor->name }}</h1>
            <div class="muted">Sponsor exposure report · {{ $edition->name }}@if ($report['tier']) · {{ $report['tier'] }}@endif</div>
        </td>
        <td style="text-align:right" class="muted">{{ $siteName }}<br>Generated {{ now($edition->timezone)->format('j F Y') }}</td>
    </tr></table>

    <table class="kpis"><tr>
        <td><div class="muted">Impressions</div><div class="n">{{ number_format($t['impressions']) }}</div></td>
        <td><div class="muted">Clicks to your website</div><div class="n">{{ number_format($t['clicks']) }}</div></td>
        <td><div class="muted">Click-through rate</div><div class="n">{{ $t['ctr'] === null ? '—' : $t['ctr'].'%' }}</div></td>
    </tr></table>

    @if ($report['context'])
        <h2>The edition at a glance</h2>
        <table class="kpis" style="margin-top:0"><tr>
            <td><div class="muted">Visitors during the season</div><div class="n">{{ number_format($report['context']['visitors']) }}</div></td>
            <td><div class="muted">Entries</div><div class="n">{{ number_format($report['context']['entries']) }}</div></td>
            <td><div class="muted">Countries</div><div class="n">{{ number_format($report['context']['countries']) }}</div></td>
        </tr></table>
    @endif

    <h2>Last 30 days — impressions per day</h2>
    <div class="bars">@foreach ($report['daily'] as $day)<span class="bar" style="height: {{ max(1, round($day['impressions'] / $report['peak'] * 88)) }}px"></span>@endforeach</div>
    <table style="width:100%" class="muted"><tr>
        <td>{{ \Carbon\Carbon::parse($report['daily'][0]['date'])->format('j M Y') }}</td>
        <td style="text-align:right">{{ \Carbon\Carbon::parse(end($report['daily'])['date'])->format('j M Y') }}</td>
    </tr></table>

    <h2>By placement</h2>
    <table class="data">
        <tr><th>Placement</th><th class="num">Impressions</th><th class="num">Clicks</th><th class="num">CTR</th></tr>
        @forelse ($report['byPlacement'] as $row)
            <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['impressions']) }}</td><td class="num">{{ number_format($row['clicks']) }}</td><td class="num">{{ $row['ctr'] === null ? '—' : $row['ctr'].'%' }}</td></tr>
        @empty
            <tr><td colspan="4" class="muted">No data yet.</td></tr>
        @endforelse
    </table>

    <h2>By month</h2>
    <table class="data">
        <tr><th>Month</th><th class="num">Impressions</th><th class="num">Clicks</th></tr>
        @forelse ($report['byMonth'] as $row)
            <tr><td>{{ $row['month'] }}</td><td class="num">{{ number_format($row['impressions']) }}</td><td class="num">{{ number_format($row['clicks']) }}</td></tr>
        @empty
            <tr><td colspan="3" class="muted">No data yet.</td></tr>
        @endforelse
    </table>

    <div class="footer">Counts only — how often the logo was shown and clicked per day and placement; no visitor data is collected. Impressions are counted when a page section with the logo is displayed, and once per email sent. Visitors: daily unique visitors of the site during the season, added up.</div>
</body>
</html>
