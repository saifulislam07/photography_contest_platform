<?php

use App\Data\CurrentEditionData;
use App\Services\CurrentEdition;

if (! function_exists('current_edition')) {
    /**
     * The active edition and its current phase (cached), or null when none is active.
     */
    function current_edition(): ?CurrentEditionData
    {
        return app(CurrentEdition::class)->get();
    }
}
