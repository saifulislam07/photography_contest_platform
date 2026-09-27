<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\JuryMember;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Public jury profiles of one edition (/admin/editions/{edition}/jury).
 */
class JuryMemberController extends Controller
{
    public function index(Edition $edition): View
    {
        return view('admin::jury.index', ['edition' => $edition, 'members' => $edition->juryMembers()->with('media')->get()]);
    }

    public function create(Edition $edition): View
    {
        return view('admin::jury.form', ['edition' => $edition, 'member' => new JuryMember(['is_published' => false])]);
    }

    public function store(Request $request, Edition $edition): RedirectResponse
    {
        $member = new JuryMember($this->validated($request));
        $member->edition_id = $edition->id;
        $member->sort_order = (int) $edition->juryMembers()->max('sort_order') + 1;
        $member->save();

        $this->syncPhoto($request, $member);

        return redirect()->route('admin.editions.jury.index', $edition)->with('status', 'Jury member added.');
    }

    public function edit(Edition $edition, JuryMember $juryMember): View
    {
        return view('admin::jury.form', ['edition' => $edition, 'member' => $juryMember]);
    }

    public function update(Request $request, Edition $edition, JuryMember $juryMember): RedirectResponse
    {
        $juryMember->update($this->validated($request));
        $this->syncPhoto($request, $juryMember);

        return redirect()->route('admin.editions.jury.index', $edition)->with('status', 'Jury member saved.');
    }

    public function destroy(Edition $edition, JuryMember $juryMember): RedirectResponse
    {
        $juryMember->delete();

        return redirect()->route('admin.editions.jury.index', $edition)->with('status', 'Jury member removed.');
    }

    public function reorder(Request $request, Edition $edition): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', Rule::exists('jury_members', 'id')->where('edition_id', $edition->id)],
        ]);

        DB::transaction(function () use ($data, $edition) {
            foreach ($data['ids'] as $position => $id) {
                JuryMember::query()->where('edition_id', $edition->id)->whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'country' => ['nullable', Rule::in(array_keys(config('countries')))],
            'title' => ['nullable', 'array'],
            'title.*' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'array'],
            'bio.*' => ['nullable', 'string', 'max:20000'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'is_published' => ['boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:10240'],
            'remove_photo' => ['boolean'],
        ]);

        foreach (['title', 'bio'] as $field) {
            $data[$field] = array_filter((array) ($data[$field] ?? []), fn ($value) => filled($value));
        }

        unset($data['photo'], $data['remove_photo']);

        return $data;
    }

    private function syncPhoto(Request $request, JuryMember $member): void
    {
        if ($request->hasFile('photo')) {
            $member->addMediaFromRequest('photo')->toMediaCollection(JuryMember::PHOTO);
        } elseif ($request->boolean('remove_photo')) {
            $member->clearMediaCollection(JuryMember::PHOTO);
        }
    }
}
