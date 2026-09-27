<?php

namespace App\Jobs;

use App\Models\Upload;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Validates and analyses an uploaded original and generates derivatives.
 *
 * STUB (Phase 8A): Phase 8B implements the pipeline — real MIME/decoding check,
 * dimensions, colour check, sha256, EXIF, perceptual hash, derivatives, status ready/rejected.
 */
class ProcessUpload implements ShouldQueue
{
    use Queueable;

    public function __construct(public Upload $upload)
    {
        $this->onQueue('media');
    }

    public function handle(): void
    {
        Log::info('ProcessUpload stub: waiting for Phase 8B', ['upload' => $this->upload->id]);
    }
}
