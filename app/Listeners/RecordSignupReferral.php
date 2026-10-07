<?php

namespace App\Listeners;

use App\Actions\Marketing\StartReferral;
use App\Models\User;
use App\Services\Marketing\IdentityHashes;
use App\Services\Marketing\ReferralSource;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;

/**
 * A new account (email or Google, Phase 24): keeps a hash of the sign-up IP for the
 * self-referral check and records the referral link or ambassador page it came through.
 */
class RecordSignupReferral
{
    public function __construct(
        private readonly Request $request,
        private readonly ReferralSource $source,
        private readonly IdentityHashes $hashes,
        private readonly StartReferral $start,
    ) {
        //
    }

    public function handle(Registered $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $ipHash = $this->hashes->ip($this->request->ip());
        $event->user->forceFill(['signup_ip_hash' => $ipHash])->saveQuietly();

        if (($source = $this->source->get($this->request)) !== null) {
            $this->start->handle($event->user, $source, $ipHash);
            $this->source->forget($this->request);
        }
    }
}
