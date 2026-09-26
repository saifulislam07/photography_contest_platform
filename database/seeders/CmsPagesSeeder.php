<?php

namespace Database\Seeders;

use App\Enums\PageTemplate;
use App\Models\Page;
use Illuminate\Database\Seeder;

/**
 * The standard CMS pages. Idempotent: existing pages (matched by slug) are left
 * untouched, so re-running never overwrites content edited in the admin.
 */
class CmsPagesSeeder extends Seeder
{
    public function run(): void
    {
        $pages = [
            ['about', 'About', PageTemplate::Default, true, '<p>Tell visitors who organises the contest and why.</p>'],
            ['rules', 'Rules', PageTemplate::Legal, true, '<p>The full contest rules. Category-specific rules are shown on each category page.</p>'],
            ['fees-and-deadlines', 'Fees & Deadlines', PageTemplate::Default, false, '<p>Entry fees and deadlines are shown from the current edition settings.</p>'],
            ['terms', 'Terms and Conditions', PageTemplate::Legal, true, '<p>Terms and conditions — to be written by the organiser.</p>'],
            ['privacy', 'Privacy Policy', PageTemplate::Legal, true, '<p>Privacy policy — to be written by the organiser.</p>'],
            ['refund-policy', 'Refund Policy', PageTemplate::Legal, true, '<p>Refund policy — to be written by the organiser.</p>'],
            ['contact', 'Contact', PageTemplate::Default, true, '<p>Questions? Get in touch using the form below.</p>'],
        ];

        foreach ($pages as $order => [$slug, $title, $template, $inFooter, $body]) {
            Page::query()->firstOrCreate(['slug' => $slug], [
                'title' => ['en' => $title],
                'body' => ['en' => $body],
                'template' => $template,
                'is_published' => true,
                'show_in_footer' => $inFooter,
                'sort_order' => $order + 1,
            ]);
        }
    }
}
