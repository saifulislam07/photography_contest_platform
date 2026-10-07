<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Analytics\Attribution;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;

/**
 * A new account (email or Google): save where it came from, if the visitor accepted
 * analytics cookies (Phase 23).
 */
class RecordSignupAttribution
{
    public function __construct(
        private readonly Attribution $attribution,
        private readonly Request $request,
    ) {
        //
    }

    public function handle(Registered $event): void
    {
        if ($event->user instanceof User) {
            $this->attribution->attach($event->user, $this->request);
        }
    }
}
