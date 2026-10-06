<?php

/*
| Home page sections per edition phase, in display order. Each key is rendered
| by the Vue component registered for it in resources/js/Pages/Public/Home.vue
| and gets its data from App\Services\HomeSections. "draft" is also used when
| no edition is active.
*/

// While entries are open, last edition's winners (if published) sell the contest.
$entryPhase = ['hero', 'countdown', 'categories', 'winners', 'prizes', 'jury', 'fees', 'faq'];

return [

    'sections' => [
        'draft' => ['hero', 'about', 'winners', 'notify'],
        'announced' => ['hero', 'about', 'countdown', 'prizes', 'jury', 'winners', 'notify'],
        'early_bird' => $entryPhase,
        'regular' => $entryPhase,
        'late' => $entryPhase,
        'closed' => ['judging', 'jury', 'timeline'],
        'judging' => ['judging', 'jury', 'timeline'],
        // The winners section shows the latest published edition (Phase 21).
        'results' => ['winners', 'notify'],
        'archived' => ['winners', 'notify'],
    ],

    // How many items the teasers show.
    'limits' => [
        'jury' => 8,
        'faq' => 5,
        'winners' => 6,
    ],

];
