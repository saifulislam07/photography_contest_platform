<?php

namespace App\Jobs;

use App\Mail\TemplateMail;
use App\Models\Export;
use App\Services\Reports\ExportRows;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Throwable;

/**
 * Streams an export to a temp file (CSV or XLSX, never the whole data set in
 * memory), stores it on the private disk and emails the requester a link.
 */
class GenerateExport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(public readonly Export $export)
    {
        $this->onQueue('exports');
    }

    public function handle(ExportRows $rows): void
    {
        $export = $this->export;
        $temp = tempnam(sys_get_temp_dir(), 'export');
        $writer = $export->format === 'xlsx' ? new XlsxWriter : new CsvWriter;
        $count = 0;

        try {
            $writer->openToFile((string) $temp);
            $writer->addRow(Row::fromValues($rows->header($export)));

            foreach ($rows->rows($export) as $row) {
                $writer->addRow(Row::fromValues($row));
                $count++;
            }

            $writer->close();

            $disk = Export::DISK;
            $path = "exports/{$export->id}.{$export->format}";
            $stream = fopen((string) $temp, 'r');
            Storage::disk($disk)->put($path, $stream);
            is_resource($stream) && fclose($stream);

            $export->forceFill(['status' => 'ready', 'disk' => $disk, 'path' => $path, 'rows' => $count, 'completed_at' => now()])->save();
        } finally {
            @unlink((string) $temp);
        }

        $export->loadMissing('user');

        Mail::to($export->user)->queue(new TemplateMail('export.ready', [
            'name' => $export->user->name,
            'export_name' => $export->type->label().$this->range(),
            'rows' => number_format($count),
            'download_url' => route('admin.exports.download', $export),
        ]));
    }

    public function failed(Throwable $e): void
    {
        $this->export->forceFill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 500)])->save();
    }

    private function range(): string
    {
        $filters = (array) $this->export->filters;

        return isset($filters['from'], $filters['to']) ? " ({$filters['from']} – {$filters['to']})" : '';
    }
}
