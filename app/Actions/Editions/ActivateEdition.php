<?php

namespace App\Actions\Editions;

use App\Models\Edition;
use Illuminate\Support\Facades\DB;

/**
 * Makes an edition the single active one. Row locks keep two concurrent
 * activations from leaving two editions active.
 */
class ActivateEdition
{
    public function __construct(private readonly SyncEditionPhase $syncPhase)
    {
        //
    }

    public function handle(Edition $edition): void
    {
        DB::transaction(function () use ($edition) {
            // Lock the currently active rows plus the target, in id order, to serialise activations.
            $locked = Edition::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $edition->id))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($locked as $other) {
                if (! $other->is($edition)) {
                    $other->forceFill(['is_active' => false])->save();
                }
            }

            $edition->forceFill(['is_active' => true])->save();
        });

        activity('editions')->performedOn($edition)->event('activated')->log('Edition activated');

        $this->syncPhase->handle($edition);
    }
}
