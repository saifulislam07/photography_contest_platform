<?php

namespace App\Console\Commands;

use App\Actions\Editions\SyncEditionPhase;
use App\Models\Edition;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('editions:sync-phase')]
#[Description('Recompute every edition\'s phase from its timeline (scheduled every minute)')]
class SyncEditionPhases extends Command
{
    public function handle(SyncEditionPhase $syncPhase): int
    {
        $changed = 0;

        Edition::query()->with('phaseWindows')->each(function (Edition $edition) use ($syncPhase, &$changed) {
            $before = $edition->current_phase;
            $after = $syncPhase->handle($edition);

            if ($before !== $after) {
                $changed++;
                $this->line("{$edition->name}: {$before->value} → {$after->value}");
            }
        });

        $this->info("Phases synced ({$changed} changed).");

        return self::SUCCESS;
    }
}
