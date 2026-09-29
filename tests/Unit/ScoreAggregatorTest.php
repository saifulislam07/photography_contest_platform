<?php

use App\Data\RankedEntry;
use App\Enums\AggregationMethod;
use App\Enums\ScoringMethod;
use App\Services\Judging\ScoreAggregator;

/**
 * @param  list<RankedEntry>  $ranking
 * @return array<int, float|null> entry id => score, in ranking order
 */
function scoresOf(array $ranking): array
{
    $out = [];
    foreach ($ranking as $row) {
        $out[$row->entryId] = $row->score;
    }

    return $out;
}

beforeEach(fn () => $this->agg = new ScoreAggregator);

it('averages scores (mean)', function () {
    $ranking = $this->agg->aggregate([
        1 => [10 => 7, 11 => 9],
        2 => [10 => 8, 11 => 8, 12 => 5],
        3 => [10 => 10],
    ], ScoringMethod::Score);

    expect(scoresOf($ranking))->toBe([3 => 10.0, 1 => 8.0, 2 => 7.0])
        ->and(array_map(fn ($r) => $r->rank, $ranking))->toBe([1, 2, 3]);
});

it('adds scores (sum)', function () {
    $ranking = $this->agg->aggregate([1 => [10 => 7, 11 => 9], 2 => [10 => 8, 11 => 8, 12 => 5]], ScoringMethod::Score, AggregationMethod::Sum);

    expect(scoresOf($ranking))->toBe([2 => 21.0, 1 => 16.0]);
});

it('drops the highest and lowest score only with four or more judges (trimmed mean)', function () {
    $ranking = $this->agg->aggregate([
        1 => [1 => 1, 2 => 6, 3 => 7, 4 => 10],       // → mean of 6, 7 = 6.5
        2 => [1 => 1, 2 => 6, 3 => 10],               // 3 judges → plain mean 5.666667
        3 => [1 => 2, 2 => 5, 3 => 5, 4 => 5, 5 => 9], // → mean of 5, 5, 5 = 5
    ], ScoringMethod::Score, AggregationMethod::TrimmedMean);

    expect(scoresOf($ranking))->toBe([1 => 6.5, 2 => 5.666667, 3 => 5.0]);
});

it('normalises each judge with z-scores so strict and generous judges weigh the same', function () {
    // Judge 10 is generous (8–10), judge 11 strict (2–4); both rank entry 1 > 2 > 3.
    $scores = [
        1 => [10 => 10, 11 => 4],
        2 => [10 => 9, 11 => 3],
        3 => [10 => 8, 11 => 2],
        // Only the strict judge saw entry 4 and liked it most.
        4 => [11 => 4],
    ];

    $raw = scoresOf($this->agg->aggregate($scores, ScoringMethod::Score));
    $z = scoresOf($this->agg->aggregate($scores, ScoringMethod::Score, AggregationMethod::Mean, true));

    // Raw means punish entry 4 for its strict judge; z-scores do not.
    // Judge 10: mean 9, sd 0.8165 → 1.2247, 0, −1.2247. Judge 11: mean 3.25, sd 0.8292 → 0.9045, −0.3015, −1.5076, 0.9045 (means of the pairs).
    expect(array_keys($raw))->toBe([1, 2, 3, 4])
        ->and(array_keys($z))->toBe([1, 4, 2, 3])
        ->and(round($z[1], 4))->toBe(1.0646)
        ->and(round($z[4], 4))->toBe(0.9045)
        ->and(round($z[2], 4))->toBe(-0.1508)
        ->and(round($z[3], 4))->toBe(-1.3662);
});

it('gives 0 to a judge without spread when normalising', function () {
    $z = scoresOf($this->agg->aggregate([1 => [10 => 5], 2 => [10 => 5]], ScoringMethod::Score, AggregationMethod::Mean, true));

    expect($z)->toBe([1 => 0.0, 2 => 0.0]);
});

it('counts yes votes in yes/no rounds', function () {
    $ranking = $this->agg->aggregate([1 => [10 => 1, 11 => 1, 12 => 0], 2 => [10 => 0, 11 => 1], 3 => [10 => 0]], ScoringMethod::YesNo);

    expect(scoresOf($ranking))->toBe([1 => 2.0, 2 => 1.0, 3 => 0.0]);
});

it('uses a Borda count in rank rounds', function () {
    // Judge 10 ranks 1,2,3 (2,1,0 points); judge 11 ranks 2,1,3 (2,1,0 points).
    $ranking = $this->agg->aggregate([
        1 => [10 => 1, 11 => 2],
        2 => [10 => 2, 11 => 1],
        3 => [10 => 3, 11 => 3],
    ], ScoringMethod::Rank);

    expect(scoresOf($ranking))->toBe([1 => 3.0, 2 => 3.0, 3 => 0.0])
        ->and($ranking[0]->tieGroup)->toBe(1)->and($ranking[1]->tieGroup)->toBe(1)
        ->and($ranking[2]->tieGroup)->toBeNull();
});

it('ranks ties together (1, 2, 2, 4) and puts unscored entries last', function () {
    $ranking = $this->agg->aggregate([
        1 => [10 => 9], 2 => [10 => 7], 3 => [10 => 7], 4 => [10 => 5], 5 => [], 6 => [10 => 5],
    ], ScoringMethod::Score, assigned: [1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 2, 6 => 1], flags: [2 => 1]);

    expect(array_map(fn ($r) => [$r->entryId, $r->rank, $r->tieGroup], $ranking))->toBe([
        [1, 1, null], [2, 2, 1], [3, 2, 1], [4, 4, 2], [6, 4, 2], [5, 6, null],
    ]);

    $unscored = end($ranking);
    expect($unscored->score)->toBeNull()->and($unscored->missing)->toBe(2)->and($unscored->judges)->toBe(0)
        ->and($ranking[1]->flags)->toBe(1);
});

it('reports missing scores per entry', function () {
    $ranking = $this->agg->aggregate([1 => [10 => 6, 11 => 8]], ScoringMethod::Score, assigned: [1 => 3]);

    expect($ranking[0]->judges)->toBe(2)->and($ranking[0]->missing)->toBe(1)->and($ranking[0]->score)->toBe(7.0);
});
