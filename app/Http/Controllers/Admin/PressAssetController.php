<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\PressAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * The press kit (Phase 21): files for journalists. The file is private; the press page shows
 * the list to everyone and download links only to approved press.
 */
class PressAssetController extends Controller
{
    /** Kept under the 16 MB request limit of the web server (deploy/nginx). */
    private const MAX_KB = 15360;

    public function index(): View
    {
        return view('admin::press.assets.index', [
            'assets' => PressAsset::query()->with('edition')->ordered()->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin::press.assets.form', ['asset' => new PressAsset(['is_published' => true]), 'editions' => $this->editions()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);
        $asset = new PressAsset($data);
        $this->storeFile($asset, $request->file('file'));
        $asset->save();

        return to_route('admin.press.assets.index')->with('status', 'Press file added.');
    }

    public function edit(PressAsset $asset): View
    {
        return view('admin::press.assets.form', ['asset' => $asset, 'editions' => $this->editions()]);
    }

    public function update(Request $request, PressAsset $asset): RedirectResponse
    {
        $asset->fill($this->validated($request, false));

        if ($request->hasFile('file')) {
            $this->deleteFiles($asset);
            $this->storeFile($asset, $request->file('file'));
        }

        $asset->save();

        return to_route('admin.press.assets.index')->with('status', 'Press file saved.');
    }

    public function destroy(PressAsset $asset): RedirectResponse
    {
        $this->deleteFiles($asset);
        $asset->delete();

        return to_route('admin.press.assets.index')->with('status', 'Press file deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'credit_line' => ['nullable', 'string', 'max:300'],
            'license_note' => ['nullable', 'string', 'max:500'],
            'edition_id' => ['nullable', 'integer', 'exists:editions,id'],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
            'is_published' => ['boolean'],
            'file' => [$creating ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf,zip', 'max:'.self::MAX_KB],
        ]);

        unset($data['file']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_published'] = (bool) ($data['is_published'] ?? false);

        return $data;
    }

    private function storeFile(PressAsset $asset, ?UploadedFile $file): void
    {
        if ($file === null) {
            return;
        }

        $name = Str::uuid()->toString();
        $asset->disk = PressAsset::DISK;
        $asset->path = $file->storeAs('press-kit', $name.'.'.strtolower($file->getClientOriginalExtension()), PressAsset::DISK);
        $asset->original_name = Str::limit($file->getClientOriginalName(), 250, '');
        $asset->mime = (string) $file->getMimeType();
        $asset->size = (int) $file->getSize();
        $asset->preview_path = null;

        // A small public preview for images (the full file stays private).
        if (str_starts_with($asset->mime, 'image/')) {
            try {
                $preview = app(ImageManager::class)->decodePath($file->getRealPath())->scaleDown(640, 640);
                $asset->preview_path = "press-previews/{$name}.webp";
                Storage::disk('public')->put($asset->preview_path, (string) $preview->encode(new WebpEncoder(quality: 78, strip: true)));
            } catch (Throwable $e) {
                report($e);
                $asset->preview_path = null;
            }
        }
    }

    private function deleteFiles(PressAsset $asset): void
    {
        if ($asset->path) {
            Storage::disk($asset->disk)->delete($asset->path);
        }

        if ($asset->preview_path) {
            Storage::disk('public')->delete($asset->preview_path);
        }
    }

    /**
     * @return array<int|string, string>
     */
    private function editions(): array
    {
        return ['' => 'Not tied to an edition'] + Edition::query()->orderByDesc('year')->pluck('name', 'id')->all();
    }
}
