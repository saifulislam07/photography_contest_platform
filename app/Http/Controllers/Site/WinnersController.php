<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Services\Gallery\OgImageRenderer;
use App\Services\Gallery\ShowcaseImages;
use App\Services\Gallery\WinnersGallery;
use App\Services\Uploads\UploadFiles;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public winners gallery and archive (Phase 21). Everything comes from
 * WinnersGallery, which only knows published editions — an embargoed year is a 404.
 */
class WinnersController extends Controller
{
    public function __construct(private readonly WinnersGallery $gallery)
    {
        //
    }

    /**
     * /winners: the latest published edition, or a "coming soon" page.
     */
    public function latest(): Response
    {
        $edition = $this->gallery->latest();

        if ($edition === null) {
            seo()->title(__('Winners'))->description(__('The winners will be showcased here once the results are announced.'));

            return Inertia::render('Public/Winners/Edition', ['showcase' => null]);
        }

        return $this->edition($edition->year);
    }

    public function edition(int $year): Response
    {
        $edition = $this->gallery->edition($year) ?? abort(404);
        $showcase = $this->gallery->showcase($edition);

        $leadCode = $showcase['overall'][0]['code'] ?? $showcase['categories'][0]['entries'][0]['code'] ?? null;

        seo()->title(__('Winners :year', ['year' => $year]))
            ->description(__('The award-winning and finalist photographs of :edition.', ['edition' => $edition->name]))
            ->image($leadCode ? route('og.winner', [$year, $leadCode]) : null);

        return Inertia::render('Public/Winners/Edition', [
            'showcase' => $showcase,
            'archive' => $this->otherYears($year),
        ])->withViewData(['preloadImage' => $showcase['cover']]);
    }

    public function category(int $year, string $category): Response
    {
        $edition = $this->gallery->edition($year) ?? abort(404);
        $data = $this->gallery->category($edition, $category) ?? abort(404);

        seo()->title(__(':category — Winners :year', ['category' => $data['category']['name'], 'year' => $year]))
            ->description(__('Winners and finalists of :category, :edition.', ['category' => $data['category']['name'], 'edition' => $edition->name]))
            ->image(route('og.winner', [$year, $data['entries'][0]['code']]));

        return Inertia::render('Public/Winners/Category', $data)
            ->withViewData(['preloadImage' => $data['entries'][0]['photo'] ?? null]);
    }

    public function entry(int $year, string $code): Response
    {
        $edition = $this->gallery->edition($year) ?? abort(404);
        $data = $this->gallery->entry($edition, $code) ?? abort(404);
        $entry = $data['entry'];

        seo()->title($entry['title'].' — '.($entry['award']['title'] ?? $entry['stageLabel']))
            ->description(Str::limit(strip_tags((string) ($entry['award']['citation'] ?? $entry['statement'] ?? __(':title, :category, :edition.', ['title' => $entry['title'], 'category' => $entry['category']['name'], 'edition' => $edition->name]))), 160))
            ->image($entry['ogImage'])
            ->type('article');

        return Inertia::render('Public/Winners/Entry', $data)
            ->withViewData(['preloadImage' => $entry['images'][0]['photo'] ?? null]);
    }

    public function archive(): Response
    {
        seo()->title(__('Archive'))->description(__('Every edition of the contest: winners, jury and categories.'));

        return Inertia::render('Public/Winners/Archive', ['editions' => $this->gallery->archive()]);
    }

    /**
     * The 1200 × 630 share card of a gallery entry, rendered once per content and cached on the public disk.
     */
    public function ogImage(int $year, string $code, OgImageRenderer $renderer, ShowcaseImages $images): HttpResponse
    {
        $edition = $this->gallery->edition($year) ?? abort(404);
        $data = $this->gallery->entry($edition, $code) ?? abort(404);
        $entry = $data['entry'];

        $text = [
            'eyebrow' => ($entry['award']['title'] ?? $entry['stageLabel']).' · '.$entry['category']['name'],
            'title' => $entry['title'],
            'byline' => $entry['photographer']['name'] ?? null,
            'site' => config('app.name').' '.$year,
        ];

        $disk = Storage::disk('public');
        $key = "og/winners/{$year}/{$code}-".substr(md5((string) json_encode($text).$entry['photo']['src']), 0, 12).'.jpg';

        if (! $disk->exists($key)) {
            $upload = Entry::query()->where('code', $code)->firstOrFail()->images()->orderBy('position')->firstOrFail()->upload;
            $photo = (string) Storage::disk(UploadFiles::diskFor('public'))->get($images->largestKey($upload));
            $disk->put($key, $renderer->render($photo, $text), ['visibility' => 'public', 'ContentType' => 'image/jpeg']);
        }

        return response((string) $disk->get($key), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * @return list<array{year: int, url: string, current: bool}>
     */
    private function otherYears(int $current): array
    {
        return $this->gallery->publishedEditions()
            ->map(fn ($edition) => ['year' => $edition->year, 'url' => route('winners.edition', $edition->year), 'current' => $edition->year === $current])
            ->values()
            ->all();
    }
}
