<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Export;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "My exports": each staff member sees and downloads only their own files.
 */
class ExportController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin::exports.index', [
            'exports' => Export::query()->where('user_id', $request->user()?->id)->latest()->limit(50)->get(),
        ]);
    }

    public function download(Request $request, Export $export): StreamedResponse
    {
        abort_unless($export->user_id === $request->user()?->id, 403);
        abort_unless($export->isReady() && Storage::disk((string) $export->disk)->exists((string) $export->path), 404);

        return Storage::disk((string) $export->disk)->download((string) $export->path, $export->filename());
    }
}
