<?php

namespace App\Events;

use App\Models\Upload;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An upload finished processing: status is ready (or rejected — see $upload->status).
 */
class UploadProcessed
{
    use Dispatchable, SerializesModels;

    public function __construct(public Upload $upload)
    {
        //
    }
}
