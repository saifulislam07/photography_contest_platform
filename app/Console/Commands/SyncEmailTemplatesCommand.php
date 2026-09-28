<?php

namespace App\Console\Commands;

use App\Actions\Emails\SyncEmailTemplates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('emails:sync-templates')]
#[Description('Add missing email templates (run after deploys that add new emails)')]
class SyncEmailTemplatesCommand extends Command
{
    public function handle(SyncEmailTemplates $sync): int
    {
        $created = $sync->handle();

        $this->info("Email templates in sync ({$created} added).");

        return self::SUCCESS;
    }
}
