<?php

namespace App\Jobs;

use App\Models\Edition;
use App\Services\Analytics\StatsBuilder;
use App\Services\Analytics\VisitorCounter;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rebuilds one edition's analytics now (Admin → Analytics → Refresh), instead of
 * waiting for the nightly `stats:build`. One at a time per edition.
 */
class BuildEditionStats implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public readonly Edition $edition)
    {
        //
    }

    public function uniqueId(): string
    {
        return (string) $this->edition->id;
    }

    public function handle(StatsBuilder $builder, VisitorCounter $visitors): void
    {
        $visitors->flush();
        $builder->build($this->edition);
    }
}
