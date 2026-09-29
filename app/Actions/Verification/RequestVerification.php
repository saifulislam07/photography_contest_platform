<?php

namespace App\Actions\Verification;

use App\Enums\EntryStatus;
use App\Enums\VerificationItem;
use App\Enums\VerificationStatus;
use App\Mail\TemplateMail;
use App\Models\Entry;
use App\Models\User;
use App\Models\VerificationRequest;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Asks the entrants of shortlisted entries for proof (original / RAW files,
 * releases) by a due date, and emails them. Entries that already have an open
 * request, or are no longer submitted, are skipped.
 */
class RequestVerification
{
    /**
     * @param  list<int>  $entryIds
     * @param  list<VerificationItem>  $items
     * @return array{created: int, skipped: list<string>}
     *
     * @throws ValidationException
     */
    public function handle(array $entryIds, array $items, ?string $message, CarbonInterface $dueAt, User $actor): array
    {
        if ($items === []) {
            throw ValidationException::withMessages(['items' => __('Choose what the entrant should send.')]);
        }

        if ($dueAt->isPast()) {
            throw ValidationException::withMessages(['due_at' => __('The due date must be in the future.')]);
        }

        $created = 0;
        $skipped = [];

        foreach (Entry::query()->whereIn('id', $entryIds)->with(['user', 'edition'])->get() as $entry) {
            $open = VerificationRequest::query()->where('entry_id', $entry->id)
                ->whereIn('status', [VerificationStatus::Requested, VerificationStatus::Submitted, VerificationStatus::Expired])->exists();

            if ($open || $entry->status !== EntryStatus::Submitted) {
                $skipped[] = $entry->code;

                continue;
            }

            $request = VerificationRequest::query()->create([
                'entry_id' => $entry->id,
                'requested_items' => array_map(fn (VerificationItem $item) => $item->value, $items),
                'message' => filled($message) ? trim((string) $message) : null,
                'due_at' => $dueAt,
                'requested_by' => $actor->id,
            ]);

            Mail::to($entry->user)->queue(new TemplateMail('verification.requested', [
                'name' => $entry->user->name,
                'entry_code' => $entry->code,
                'entry_title' => $entry->title ?: __('Untitled'),
                'deadline' => $entry->edition->toLocal($dueAt)->format('j F Y, H:i').' ('.$entry->edition->timezone.')',
                'items' => $request->itemLabels(),
                'message' => (string) $request->message,
                'upload_url' => route('account.verification.show', $request),
            ]));

            $created++;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }
}
