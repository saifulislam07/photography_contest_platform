<?php

namespace App\Http\Controllers\Account;

use App\Actions\Privacy\RequestDataExport;
use App\Actions\Privacy\ScheduleAccountDeletion;
use App\Http\Controllers\Controller;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Your data" in account settings: download a copy, delete the account.
 */
class PrivacyController extends Controller
{
    public function export(Request $request, RequestDataExport $export): RedirectResponse
    {
        $export->handle($this->user($request));

        return back()->with('status', 'export-requested');
    }

    public function download(Request $request, PrivacyRequest $privacyRequest): StreamedResponse
    {
        abort_unless($privacyRequest->user_id === $this->user($request)->id, 403);
        abort_unless($privacyRequest->isDownloadable(), 404);

        activity('privacy')->causedBy($request->user())->performedOn($privacyRequest)->event('export_downloaded')->log('Data export downloaded');

        return Storage::disk((string) $privacyRequest->disk)->download((string) $privacyRequest->path, 'my-data-'.now()->format('Y-m-d').'.zip');
    }

    public function requestDeletion(Request $request, ScheduleAccountDeletion $schedule): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $schedule->handle($this->user($request));

        return back()->with('status', 'deletion-scheduled');
    }

    public function cancelDeletion(Request $request, ScheduleAccountDeletion $schedule): RedirectResponse
    {
        $schedule->handle($this->user($request), cancel: true);

        return back()->with('status', 'deletion-cancelled');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
