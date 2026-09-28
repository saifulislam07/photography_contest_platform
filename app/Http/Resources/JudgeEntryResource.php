<?php

namespace App\Http\Resources;

use App\Models\EntryImage;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\Score;
use App\Services\Uploads\PrivateMediaUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * THE blind data contract: everything a judge's browser receives about an
 * entry. Only the assignment id (opaque), the public entry code, the category
 * name, what the round allows (title, captions, series statement), short-lived
 * signed preview URLs and the judge's own score.
 *
 * Never: user id, name, country, email, original file names, EXIF, order or
 * upload ids. tests/Support/BlindContract.php enforces this on every judge
 * endpoint — add fields here only after checking them against that list.
 *
 * @property RoundAssignment $resource
 */
class JudgeEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $assignment = $this->resource;
        $entry = $assignment->entry;
        /** @var JudgingRound $round */
        $round = $assignment->round;
        $urls = app(PrivateMediaUrls::class);
        // Set by the controller (App\Http\Controllers\Judge\RoundController::withScores).
        $score = $assignment->relationLoaded('judgeScore') ? $assignment->getRelation('judgeScore') : null;

        return [
            'id' => $assignment->id,
            'code' => $entry->code,
            'category' => (string) $entry->category->name,
            'isSeries' => $entry->isSeries(),
            'title' => $round->show_titles ? $entry->title : null,
            'statement' => $round->show_series_statement && $entry->isSeries() ? $entry->statement : null,
            'images' => $entry->images->map(fn (EntryImage $image) => [
                'position' => $image->position,
                'title' => $round->show_titles && $entry->isSeries() ? $image->title : null,
                'caption' => $round->show_captions ? $image->caption : null,
                // Aspect ratio only (layout without shifts); no dimensions from the original file.
                'ratio' => $image->upload?->width && $image->upload->height ? round($image->upload->width / $image->upload->height, 4) : null,
                'thumb' => $image->upload ? $urls->forAssignedJudge($image->upload, 'thumb') : null,
                'preview' => $image->upload ? $urls->forAssignedJudge($image->upload, 'preview') : null,
            ])->values()->all(),
            'score' => ! $score instanceof Score ? null : [
                'value' => $score->value,
                'comment' => $score->comment,
                'flagged' => $score->flagged,
                'revision' => $score->client_revision,
            ],
        ];
    }
}
