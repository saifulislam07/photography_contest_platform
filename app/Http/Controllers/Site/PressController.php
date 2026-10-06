<?php

namespace App\Http\Controllers\Site;

use App\Enums\PressRequestStatus;
use App\Http\Controllers\Controller;
use App\Mail\TemplateMail;
use App\Models\EntryImage;
use App\Models\Post;
use App\Models\PressAsset;
use App\Models\PressRequest;
use App\Services\Gallery\PressAccess;
use App\Services\Gallery\ShowcaseImages;
use App\Services\Gallery\WinnersGallery;
use App\Services\Uploads\UploadFiles;
use App\Settings\GallerySettings;
use App\Settings\GeneralSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The press area (Phase 21): press releases (news posts tagged "press"), the press kit and
 * the award-winning images. Everyone sees the list; downloading needs a press request
 * approved by staff, then short-lived signed links.
 */
class PressController extends Controller
{
    public function __construct(
        private readonly PressAccess $access,
        private readonly WinnersGallery $gallery,
    ) {
        //
    }

    public function show(Request $request): Response
    {
        $press = $this->access->current($request);
        $edition = $this->gallery->latest();
        $link = fn (string $type, int $id) => $press ? $this->access->downloadUrl($press, $type, $id) : null;

        seo()->title(__('Press'))->description(__('Press releases, the press kit and award-winning images for the media.'));

        return Inertia::render('Public/Press', [
            'releases' => Post::query()->published()->tagged(Post::PRESS_TAG)->latest('published_at')->limit(12)->get()
                ->map(fn (Post $post) => [
                    'title' => $post->title,
                    'excerpt' => $post->excerpt,
                    'date' => $post->published_at?->toIso8601ZuluString(),
                    'url' => route('blog.show', $post->slug),
                ])->values()->all(),
            'assets' => PressAsset::query()->published()->ordered()->get()->map(fn (PressAsset $asset) => [
                'id' => $asset->id,
                'title' => $asset->title,
                'description' => $asset->description,
                'credit' => $asset->credit_line,
                'license' => $asset->license_note,
                'type' => $asset->extension(),
                'size' => $asset->humanSize(),
                'preview' => $asset->previewUrl(),
                'download' => $link('asset', $asset->id),
            ])->values()->all(),
            'edition' => $edition ? ['name' => $edition->name, 'year' => $edition->year, 'url' => route('winners.edition', $edition->year)] : null,
            'images' => $edition ? array_map(fn (array $entry) => [
                ...$entry,
                'files' => array_map(fn (array $file) => [...$file, 'download' => $link('image', $file['id'])], $entry['files']),
            ], $this->gallery->pressImages($edition)) : [],
            'access' => $press ? [
                'name' => $press->name,
                'outlet' => $press->outlet,
                'expiresAt' => $press->access_expires_at?->toIso8601ZuluString(),
                'linkMinutes' => app(GallerySettings::class)->press_link_minutes,
            ] : null,
            'contact' => app(GeneralSettings::class)->press_email ?: app(GeneralSettings::class)->support_email,
        ]);
    }

    public function requestAccess(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'outlet' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'website' => ['nullable', 'url:https,http', 'max:255'],
            'message' => ['nullable', 'string', 'max:1000'],
            'credit' => ['accepted'],
        ]);

        $email = Str::lower($data['email']);
        $existing = PressRequest::query()->where('email', $email)->latest('id')->first();

        // Already approved: send the personal link again instead of a second request.
        if ($existing !== null && $existing->hasAccess()) {
            Mail::to($existing->email)->queue(new TemplateMail('press.access_granted', [
                'name' => $existing->name,
                'outlet' => $existing->outlet,
                'access_url' => $this->access->accessUrl($existing),
                'expires_on' => $existing->access_expires_at?->toFormattedDayDateString() ?? '',
            ]));

            return back()->with('status', __('You already have access: we emailed your personal link again.'));
        }

        if ($existing !== null && $existing->status === PressRequestStatus::Pending) {
            return back()->with('status', __('Your request is already with our press team. We will email you soon.'));
        }

        $press = PressRequest::query()->create([...Arr::except($data, ['credit']), 'email' => $email, 'ip' => $request->ip()]);

        Mail::to($press->email)->queue(new TemplateMail('press.request_received', ['name' => $press->name, 'outlet' => $press->outlet]));

        $general = app(GeneralSettings::class);
        Mail::to($general->press_email ?: $general->support_email)->queue(new TemplateMail('press.request_staff', [
            'name' => $press->name,
            'outlet' => $press->outlet,
            'email' => $press->email,
            'website' => (string) $press->website,
            'message' => (string) $press->message,
            'admin_url' => route('admin.press.requests.index'),
        ]));

        return back()->with('status', __('Thank you. We will review your request and email you within two working days.'));
    }

    /**
     * The personal link from the approval email (signed): remembers the access in this browser.
     */
    public function access(Request $request, PressRequest $pressRequest): RedirectResponse
    {
        if (! $pressRequest->hasAccess()) {
            return to_route('press')->with('status', __('This press link has expired or was withdrawn. Request access again below.'));
        }

        $this->access->remember($request, $pressRequest);

        return to_route('press')->with('status', __('Welcome, :name. The download links are now available.', ['name' => $pressRequest->name]));
    }

    public function leave(Request $request): RedirectResponse
    {
        $this->access->forget($request);

        return to_route('press');
    }

    /**
     * A signed, short-lived download link. Works only while the request is approved.
     */
    public function download(PressRequest $pressRequest, string $type, int $id, WinnersGallery $gallery, ShowcaseImages $images): StreamedResponse
    {
        abort_unless($pressRequest->hasAccess(), 403, __('This press access has expired or was withdrawn.'));

        if ($type === 'asset') {
            $asset = PressAsset::query()->published()->findOrFail($id);
            $response = Storage::disk($asset->disk)->download($asset->path, $asset->original_name);
            $what = $asset->title;
        } else {
            $image = EntryImage::query()->with(['entry.edition', 'upload'])->findOrFail($id);
            abort_unless($gallery->isPressImage($image), 404);

            $key = $images->hasPressImage($image->upload) ? ShowcaseImages::pressKey($image->upload_id) : UploadFiles::derivativeKeys($image->upload_id)['preview'];
            $name = Str::slug($image->entry->edition->year.' '.($image->entry->title ?: $image->entry->code)).'-'.$image->entry->code.'-'.$image->position.'.jpg';
            $response = Storage::disk(UploadFiles::diskFor('preview'))->download($key, $name);
            $what = $image->entry->code;
        }

        $pressRequest->forceFill(['downloads_count' => $pressRequest->downloads_count + 1, 'last_download_at' => now()])->saveQuietly();
        activity('press')->performedOn($pressRequest)->event('downloaded')->withProperties(['type' => $type, 'id' => $id])->log("Press download: {$what}");

        return $response;
    }
}
