<?php

namespace App\Jobs;

use App\Actions\Results\IssueCertificate;
use App\Enums\CertificateType;
use App\Models\Entry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateCertificate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $entryId, public readonly CertificateType $type)
    {
        //
    }

    public function handle(IssueCertificate $issue): void
    {
        if ($entry = Entry::query()->find($this->entryId)) {
            $issue->handle($entry, $this->type);
        }
    }
}
