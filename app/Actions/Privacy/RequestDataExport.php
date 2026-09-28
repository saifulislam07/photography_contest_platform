<?php

namespace App\Actions\Privacy;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Jobs\BuildDataExport;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Queue a data export for the user (at most one per day).
 */
class RequestDataExport
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user): PrivacyRequest
    {
        $recent = PrivacyRequest::query()
            ->where('user_id', $user->id)
            ->where('type', PrivacyRequestType::Export)
            ->whereNotIn('status', [PrivacyRequestStatus::Failed])
            ->where('created_at', '>', now()->subDay())
            ->exists();

        if ($recent) {
            throw ValidationException::withMessages(['export' => __('You can request one export per day. The last one is listed below.')]);
        }

        $request = PrivacyRequest::query()->create([
            'user_id' => $user->id,
            'type' => PrivacyRequestType::Export,
            'status' => PrivacyRequestStatus::Pending,
        ]);

        BuildDataExport::dispatch($request);

        return $request;
    }
}
