<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\BuildEditionStats;
use App\Models\Edition;
use App\Services\Analytics\AnalyticsReport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Analytics (Phase 23): one edition's dashboard from the aggregate tables,
 * any section as CSV, and an on-demand rebuild of the aggregates.
 */
class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsReport $report): View
    {
        $editions = Edition::query()->orderByDesc('year')->get();
        $edition = $editions->firstWhere('id', (int) $request->query('edition'))
            ?? $editions->firstWhere('id', current_edition()?->id)
            ?? $editions->first();
        abort_if($edition === null, 404);

        $stat = $report->snapshot($edition);
        $countries = $report->countries($edition);

        return view('admin::analytics.index', [
            'editions' => $editions,
            'edition' => $edition,
            'stat' => $stat,
            'totals' => $report->totals($edition),
            'cumulative' => $report->cumulative($edition),
            'funnel' => $report->funnel($stat),
            'countries' => $countries,
            'map' => collect($countries)->filter(fn (array $c) => strlen($c['country']) === 2 && $c['entries_paid'] > 0)
                ->mapWithKeys(fn (array $c) => [$c['country'] => $c['entries_paid']])->all(),
            'gateways' => $report->gateways($edition),
            'coupons' => $report->coupons($edition),
            'categories' => $report->categories($edition),
            'sources' => $report->attribution($edition, 'source'),
            'campaigns' => $report->attribution($edition, 'campaign'),
        ]);
    }

    public function csv(Edition $edition, string $section, AnalyticsReport $report): StreamedResponse
    {
        abort_unless(in_array($section, AnalyticsReport::SECTIONS, true), 404);
        $rows = $report->csv($edition, $section);
        $name = Str::slug($edition->name)."-{$section}-".now()->format('Ymd').'.csv';

        activity('reports')->causedBy(request()->user())->performedOn($edition)->event('analytics_exported')
            ->withProperties(['section' => $section, 'rows' => count($rows)])->log("Analytics {$section} exported");

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8 with a BOM

            if ($rows !== []) {
                fputcsv($out, array_keys($rows[0]), escape: '\\');
            }

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) === 1 ? "'".$v : $v, array_values($row)), escape: '\\');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function refresh(Edition $edition): RedirectResponse
    {
        BuildEditionStats::dispatch($edition);

        return back()->with('status', 'Rebuilding the figures of '.$edition->name.' — reload in a minute.');
    }
}
