<?php

namespace App\Services\Gallery;

use App\Models\PressRequest;
use App\Settings\GallerySettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Press downloads (Phase 21): an approved journalist opens the emailed link (signed, valid
 * until their access expires), which remembers the approval in their session; every
 * download link on the press page is then a separate signed URL that works for a short time.
 */
class PressAccess
{
    public const SESSION_KEY = 'press_request_id';

    public function __construct(private readonly GallerySettings $settings)
    {
        //
    }

    public function current(Request $request): ?PressRequest
    {
        $id = $request->session()->get(self::SESSION_KEY);
        $press = $id ? PressRequest::query()->find($id) : null;

        if ($press !== null && ! $press->hasAccess()) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        return $press;
    }

    public function remember(Request $request, PressRequest $press): void
    {
        $request->session()->put(self::SESSION_KEY, $press->id);
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    /**
     * The personal link in the approval email.
     */
    public function accessUrl(PressRequest $press): string
    {
        return URL::temporarySignedRoute('press.access', $press->access_expires_at ?? now(), ['pressRequest' => $press->id]);
    }

    /**
     * @param  'asset'|'image'  $type
     */
    public function downloadUrl(PressRequest $press, string $type, int $id): string
    {
        return URL::temporarySignedRoute('press.download', now()->addMinutes(max(1, $this->settings->press_link_minutes)), [
            'pressRequest' => $press->id,
            'type' => $type,
            'id' => $id,
        ]);
    }
}
