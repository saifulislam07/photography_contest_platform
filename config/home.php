<?php

/*
| Home page sections per edition phase, in display order. Each key is rendered
| by the Vue component registered for it in resources/js/Pages/Public/Home.vue
| and gets its data from App\Services\HomeSections. "draft" is also used when
| no edition is active.
*/

$entryPhase = ['hero', 'countdown', 'categories', 'prizes', 'jury', 'fees', 'faq'];

return [

    'sections' => [
        'draft' => ['hero', 'about', 'notify'],
        'announced' => ['hero', 'about', 'countdown', 'prizes', 'jury', 'notify'],
        'early_bird' => $entryPhase,
        'regular' => $entryPhase,
        'late' => $entryPhase,
        'closed' => ['judging', 'jury', 'timeline'],
        'judging' => ['judging', 'jury', 'timeline'],
        // Phase 21 fills the winners section with real results.
        'results' => ['winners', 'notify'],
        'archived' => ['winners', 'notify'],
    ],

    // How many items the teasers show.
    'limits' => [
        'jury' => 8,
        'faq' => 5,
    ],

];
