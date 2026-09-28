<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Judging\InviteJudge;
use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\Judge;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Judge logins of an edition (/admin/editions/{edition}/judges): invite,
 * link to a public jury profile, chair, deactivate.
 */
class JudgeController extends Controller
{
    public function index(Edition $edition): View
    {
        $judges = Judge::query()->where('edition_id', $edition->id)
            ->with(['user:id,name,email,two_factor_confirmed_at,password,updated_at', 'juryMember:id,name'])
            ->withCount(['assignments', 'conflicts'])
            ->orderByDesc('is_chair')->orderBy('id')->get();

        return view('admin::judging.judges', [
            'edition' => $edition,
            'judges' => $judges,
            'profiles' => $edition->juryMembers()->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, Edition $edition, InviteJudge $invite): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'jury_member_id' => ['nullable', Rule::exists('jury_members', 'id')->where('edition_id', $edition->id)],
            'is_chair' => ['boolean'],
        ]);

        $judge = $invite->handle($edition, $data['email'], $data['name'], $data['jury_member_id'] ?? null, $request->boolean('is_chair'), $request->user());

        return back()->with('status', "Invitation sent to {$judge->user->email}.");
    }

    public function update(Request $request, Edition $edition, Judge $judge): RedirectResponse
    {
        $data = $request->validate([
            'jury_member_id' => ['nullable', Rule::exists('jury_members', 'id')->where('edition_id', $edition->id)],
            'is_chair' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $judge->update([
            'jury_member_id' => $data['jury_member_id'] ?? null,
            'is_chair' => $request->boolean('is_chair'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('status', 'Judge saved. Regenerate draft round assignments to apply an activity change.');
    }

    public function destroy(Edition $edition, Judge $judge): RedirectResponse
    {
        if ($judge->assignments()->exists()) {
            $judge->update(['is_active' => false]);

            return back()->with('status', 'The judge has assignments, so they were deactivated instead of removed.');
        }

        $judge->delete();

        return back()->with('status', 'Judge removed from this edition.');
    }
}
