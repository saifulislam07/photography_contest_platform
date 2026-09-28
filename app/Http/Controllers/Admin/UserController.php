<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Users\AssignRoles;
use App\Actions\Users\BlockUser;
use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Order;
use App\Models\User;
use App\Services\Impersonation;
use App\Services\Reports\FinanceReport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Activitylog\Models\Activity;

/**
 * Admin → Users: search, profile with entries/orders/emails/activity, roles,
 * block, resend verification and impersonation.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'country' => ['nullable', 'string', 'size:2'],
            'entries' => ['nullable', 'in:1'],
            'paid' => ['nullable', 'in:1'],
            'blocked' => ['nullable', 'in:1'],
        ]);

        $users = User::query()
            ->with('roles:id,name')
            ->withCount(['entries', 'entries as submitted_count' => fn (Builder $q) => $q->where('status', EntryStatus::Submitted)])
            ->when($filters['q'] ?? null, fn (Builder $q, $term) => $q->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
            ->when($filters['role'] ?? null, fn (Builder $q, $role) => $q->role($role))
            ->when($filters['country'] ?? null, fn (Builder $q, $country) => $q->where('country', strtoupper($country)))
            ->when($filters['entries'] ?? null, fn (Builder $q) => $q->has('entries'))
            ->when($filters['paid'] ?? null, fn (Builder $q) => $q->whereHas('orders', fn (Builder $o) => $o->whereIn('status', FinanceReport::PAID_STATUSES)))
            ->when($filters['blocked'] ?? null, fn (Builder $q) => $q->whereNotNull('blocked_at'))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin::users.index', ['users' => $users, 'roles' => Role::cases()]);
    }

    public function show(User $user): View
    {
        $user->load(['profile', 'roles']);

        return view('admin::users.show', [
            'user' => $user,
            'entries' => $user->entries()->with(['category', 'edition:id,name,year'])->latest('id')->limit(50)->get(),
            'orders' => Order::query()->where('user_id', $user->id)->withCount('items')->latest('id')->limit(30)->get(),
            'emails' => EmailLog::query()->where('email', $user->email)->latest('id')->limit(30)->get(),
            'activity' => Activity::query()
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $c) => $c->where('causer_type', $user->getMorphClass())->where('causer_id', $user->id))
                    ->orWhere(fn (Builder $s) => $s->where('subject_type', $user->getMorphClass())->where('subject_id', $user->id)))
                ->with('causer')->latest('id')->limit(40)->get(),
            'roles' => Role::cases(),
            'canImpersonate' => ! $user->isStaff() && $user->blocked_at === null && ! app(Impersonation::class)->active(),
        ]);
    }

    public function roles(Request $request, User $user, AssignRoles $assign): RedirectResponse
    {
        $data = $request->validate([
            'roles' => ['array'],
            'roles.*' => [Rule::enum(Role::class)],
        ]);

        $this->authorized(fn () => $assign->handle($user, array_map(fn (string $r) => Role::from($r), $data['roles'] ?? []), $request->user()));

        return back()->with('status', 'Roles updated.');
    }

    public function block(Request $request, User $user, BlockUser $block): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $this->authorized(fn () => $block->handle($user, $request->user(), true, $data['reason']));

        return back()->with('status', "{$user->email} is blocked and will be signed out.");
    }

    public function unblock(Request $request, User $user, BlockUser $block): RedirectResponse
    {
        $this->authorized(fn () => $block->handle($user, $request->user(), false));

        return back()->with('status', "{$user->email} can sign in again.");
    }

    public function resendVerification(Request $request, User $user): RedirectResponse
    {
        abort_if($user->hasVerifiedEmail(), 409, 'The address is already verified.');

        $user->sendEmailVerificationNotification();

        activity('users')->performedOn($user)->causedBy($request->user())->event('verification_resent')
            ->log("Verification email resent to {$user->email}");

        return back()->with('status', "Verification email sent to {$user->email}.");
    }

    public function impersonate(Request $request, User $user, Impersonation $impersonation): RedirectResponse
    {
        $this->authorized(fn () => $impersonation->start($request->user(), $user));

        return redirect()->to($user->usesPhotographerPanel() ? route('account.dashboard') : '/');
    }

    private function authorized(callable $action): void
    {
        try {
            $action();
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        }
    }
}
