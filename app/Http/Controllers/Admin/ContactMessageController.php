<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Inbox of contact form messages.
 */
class ContactMessageController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');

        return view('admin::contact.index', [
            'status' => $status,
            'messages' => ContactMessage::query()
                ->when($status === 'open', fn ($query) => $query->whereNull('handled_at'))
                ->when($status === 'handled', fn ($query) => $query->whereNotNull('handled_at'))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'openCount' => ContactMessage::query()->whereNull('handled_at')->count(),
        ]);
    }

    public function show(ContactMessage $contactMessage): View
    {
        return view('admin::contact.show', ['message' => $contactMessage->load(['user', 'handledBy'])]);
    }

    public function toggleHandled(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $handled = $contactMessage->handled_at === null;

        $contactMessage->forceFill([
            'handled_at' => $handled ? now() : null,
            'handled_by' => $handled ? $request->user()?->id : null,
        ])->save();

        return back()->with('status', $handled ? 'Marked as handled.' : 'Reopened.');
    }
}
