<?php

use App\Actions\Editions\ActivateEdition;
use App\Enums\EditionPhase;
use App\Enums\UploadStatus;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Upload;
use App\Models\User;

/*
 * Helpers shared by the entry tests (loaded with require_once by each test file).
 */

function rulesEdition(EditionPhase $phase = EditionPhase::EarlyBird): Edition
{
    $edition = Edition::factory()->create();
    app(ActivateEdition::class)->handle($edition);
    $edition->forceFill(['current_phase' => $phase])->save();

    return $edition;
}

function readyUpload(User $user, Category $category, UploadStatus $status = UploadStatus::Ready): Upload
{
    return Upload::factory()->for($user)->status($status)->create([
        'edition_id' => $category->edition_id,
        'category_id' => $category->id,
    ]);
}
