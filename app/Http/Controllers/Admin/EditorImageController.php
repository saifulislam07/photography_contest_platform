<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives images dropped into the rich text editor and stores them in medialibrary.
 */
class EditorImageController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'image', 'mimes:jpeg,png,webp,gif', 'max:10240'],
        ]);

        $image = ContentImage::create(['uploaded_by' => $request->user()?->id]);
        $media = $image->addMediaFromRequest('file')->toMediaCollection(ContentImage::COLLECTION);

        return response()->json([
            'url' => $media->getUrl('content'),
            'href' => $media->getUrl(),
        ], 201);
    }
}
