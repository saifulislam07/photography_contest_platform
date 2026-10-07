<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Marketing\SaveAmbassador;
use App\Enums\ReferralStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Ambassador;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Marketing → Ambassadors (Phase 24): photographers with a personal landing page
 * (/a/{code}) and a dashboard of the sign-ups that came through it.
 */
class AmbassadorController extends Controller
{
    public function index(): View
    {
        return view('admin::marketing.ambassadors.index', [
            'ambassadors' => Ambassador::query()->with('user:id,name,email,country')
                ->withCount([
                    'referrals as signups_count' => fn ($q) => $q->where('status', '!=', ReferralStatus::Blocked->value),
                    'referrals as paid_count' => fn ($q) => $q->whereNotNull('paid_at')->where('status', '!=', ReferralStatus::Blocked->value),
                ])->orderByDesc('is_active')->orderBy('code')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin::marketing.ambassadors.form', ['ambassador' => new Ambassador(['is_active' => true]), 'email' => null]);
    }

    public function store(Request $request, SaveAmbassador $save): RedirectResponse
    {
        $data = $this->validated($request, null);
        $user = User::query()->where('email', $data['email'])->first();

        if ($user === null) {
            throw ValidationException::withMessages(['email' => 'No account uses this email. The ambassador must register first.']);
        }
        if ($user->isStaff()) {
            throw ValidationException::withMessages(['email' => 'Staff accounts cannot be ambassadors.']);
        }
        if (Ambassador::query()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => 'This account already has an ambassador page.']);
        }

        /** @var User $actor */
        $actor = $request->user();
        $save->handle($user, null, $this->fields($data), $request->file('photo'), $actor);

        return redirect()->route('admin.ambassadors.index')->with('status', "{$user->name} is now an ambassador.");
    }

    public function edit(Ambassador $ambassador): View
    {
        return view('admin::marketing.ambassadors.form', ['ambassador' => $ambassador, 'email' => $ambassador->user->email]);
    }

    public function update(Request $request, Ambassador $ambassador, SaveAmbassador $save): RedirectResponse
    {
        $data = $this->validated($request, $ambassador);
        /** @var User $actor */
        $actor = $request->user();
        $save->handle($ambassador->user, $ambassador, $this->fields($data), $request->file('photo'), $actor);

        return redirect()->route('admin.ambassadors.index')->with('status', 'Ambassador saved.');
    }

    public function destroy(Request $request, Ambassador $ambassador): RedirectResponse
    {
        $user = $ambassador->user;

        if ($ambassador->photo_path) {
            Storage::disk('public')->delete($ambassador->photo_path);
        }

        $ambassador->delete(); // past referrals keep counting, without the page
        $user->removeRole(Role::Ambassador->value);

        activity('marketing')->causedBy($request->user())->performedOn($user)->event('ambassador_removed')->log("{$user->name} is no longer an ambassador");

        return redirect()->route('admin.ambassadors.index')->with('status', 'Ambassador removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Ambassador $ambassador): array
    {
        return $request->validate([
            'email' => [$ambassador ? 'nullable' : 'required', 'email'],
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('ambassadors', 'code')->ignore($ambassador?->id)],
            'headline' => ['nullable', 'string', 'max:160'],
            'quote' => ['nullable', 'string', 'max:600'],
            'discount_percent' => ['nullable', 'integer', 'between:1,50'],
            'is_active' => ['boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:10240'],
        ], ['code.regex' => 'Use lower-case letters, digits and hyphens, e.g. “rina-dhaka”.']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{code: string, headline: string|null, quote: string|null, discount_percent: int|null, is_active: bool}
     */
    private function fields(array $data): array
    {
        return [
            'code' => (string) $data['code'],
            'headline' => $data['headline'] ?? null,
            'quote' => $data['quote'] ?? null,
            'discount_percent' => isset($data['discount_percent']) ? (int) $data['discount_percent'] : null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }
}
