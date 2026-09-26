<?php

use App\Data\CurrentEditionData;
use App\Services\CurrentEdition;
use App\Services\SeoManager;

if (! function_exists('current_edition')) {
    /**
     * The active edition and its current phase (cached), or null when none is active.
     */
    function current_edition(): ?CurrentEditionData
    {
        return app(CurrentEdition::class)->get();
    }
}

if (! function_exists('seo')) {
    /**
     * SEO metadata for the current request, e.g. seo()->title('About')->description('…').
     */
    function seo(): SeoManager
    {
        return SeoManager::current();
    }
}
