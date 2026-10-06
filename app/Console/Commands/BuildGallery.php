<?php

namespace App\Console\Commands;

use App\Jobs\BuildShowcase;
use App\Services\Gallery\WinnersGallery;
use Illuminate\Console\Command;

/**
 * (Re)builds the winners gallery images of published editions (Phase 21).
 */
class BuildGallery extends Command
{
    protected $signature = 'gallery:build
        {year? : One edition (default: every published edition)}
        {--force : Rebuild images that already exist}
        {--queue : Queue the work instead of doing it now}';

    protected $description = 'Make the winners gallery and press images of published editions';

    public function handle(WinnersGallery $gallery): int
    {
        $editions = $this->argument('year')
            ? collect([$gallery->edition((int) $this->argument('year'))])->filter()
            : $gallery->publishedEditions();

        if ($editions->isEmpty()) {
            $this->warn('No published edition found.');

            return self::FAILURE;
        }

        foreach ($editions as $edition) {
            $job = new BuildShowcase($edition, (bool) $this->option('force'));
            $this->option('queue') ? dispatch($job) : dispatch_sync($job);
            $this->info(($this->option('queue') ? 'Queued ' : 'Built ').$edition->name);
        }

        return self::SUCCESS;
    }
}
