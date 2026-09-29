<?php

namespace App\Http\Controllers\Account;

use App\Actions\Payouts\SubmitPayoutDetails;
use App\Enums\PayoutMethod;
use App\Http\Controllers\Controller;
use App\Models\PrizePayout;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A winner enters how to be paid. The saved details are never sent back to the
 * browser in full — only masked hints — so a shared screen reveals little.
 */
class PayoutController extends Controller
{
    public function show(Request $request, PrizePayout $payout): Response
    {
        $this->owner($request, $payout);
        $payout->load(['award.prize', 'award.entry', 'award.edition']);

        seo()->title(__('Prize payment'))->noindex();

        return Inertia::render('User/Payout', [
            'payout' => [
                'id' => $payout->id,
                'prize' => $payout->award->title(),
                'edition' => $payout->award->edition->name,
                'entryTitle' => $payout->award->entry->title,
                'amount' => $payout->money()->format(),
                'status' => $payout->status->value,
                'statusLabel' => __($payout->status->label()),
                'acceptsDetails' => $payout->status->acceptsDetails(),
                'method' => $payout->method?->value,
                'saved' => $payout->method ? collect($payout->details ?? [])->map(fn (string $value) => $this->mask($value))->all() : [],
                'submittedAt' => $payout->details_submitted_at?->toIso8601ZuluString(),
                'paidAt' => $payout->paid_at?->toIso8601ZuluString(),
                'reference' => $payout->reference,
            ],
            'methods' => collect(PayoutMethod::cases())->map(fn (PayoutMethod $method) => [
                'value' => $method->value,
                'label' => __($method->label()),
                'fields' => collect($method->fields())->map(fn (array $field, string $key) => [
                    'key' => $key,
                    'label' => __($field[0]),
                    'required' => in_array('required', $field[1], true),
                    'multiline' => $key === 'instructions' || $key === 'bank_address',
                ])->values(),
            ]),
        ]);
    }

    public function update(Request $request, PrizePayout $payout, SubmitPayoutDetails $submit): RedirectResponse
    {
        $user = $this->owner($request, $payout);

        $method = PayoutMethod::tryFrom((string) $request->input('method'));
        $request->validate(['method' => ['required', Rule::enum(PayoutMethod::class)]]);

        $rules = collect($method?->fields() ?? [])->mapWithKeys(fn (array $field, string $key) => ["details.{$key}" => $field[1]])->all();
        $data = $request->validate($rules, [], collect($method?->fields() ?? [])->mapWithKeys(fn (array $field, string $key) => ["details.{$key}" => strtolower($field[0])])->all());

        $submit->handle($payout, $user, $method ?? PayoutMethod::Other, (array) ($data['details'] ?? []));

        return back()->with('status', 'payout-details-saved');
    }

    private function owner(Request $request, PrizePayout $payout): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($payout->user_id === $user->id, 404);

        return $user;
    }

    private function mask(string $value): string
    {
        $length = mb_strlen($value);

        return $length <= 4 ? str_repeat('•', $length) : str_repeat('•', min(8, $length - 4)).mb_substr($value, -4);
    }
}
