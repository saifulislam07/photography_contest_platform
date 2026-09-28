<?php

namespace Database\Seeders;

use App\Actions\Emails\SyncEmailTemplates;
use Illuminate\Database\Seeder;

/**
 * Built-in email templates (App\Services\Mail\TemplateCatalog). Safe to rerun:
 * existing text is kept.
 */
class EmailTemplateSeeder extends Seeder
{
    public function run(SyncEmailTemplates $sync): void
    {
        $sync->handle();
    }
}
