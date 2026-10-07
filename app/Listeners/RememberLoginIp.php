<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Marketing\IdentityHashes;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Keeps a hash of the IP of each sign-in (Phase 24), so a referral from the same
 * connection as the referrer is recognised. The address itself is never stored.
 */
class RememberLoginIp
{
    public function __construct(
        private readonly Request $request,
        private readonly IdentityHashes $hashes,
    ) {
        //
    }

    public function handle(Login $event): void
    {
        if ($event->user instanceof User && ($hash = $this->hashes->ip($this->request->ip())) !== null && $event->user->last_login_ip_hash !== $hash) {
            $event->user->forceFill(['last_login_ip_hash' => $hash])->saveQuietly();
        }
    }
}
