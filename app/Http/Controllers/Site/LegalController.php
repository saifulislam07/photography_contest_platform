<?php

namespace App\Http\Controllers\Site;

use App\Enums\TermsType;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\TermsVersion;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /terms, /privacy, /rules — the latest published version with its date and the
 * version history. Until a version is published, the CMS page with the same
 * slug is shown instead.
 */
class LegalController extends Controller
{
    public function show(string $type): Response
    {
        $termsType = TermsType::from($type);
        $versions = $this->publishedVersions($termsType);
        $current = $versions->first();

        if ($current === null) {
            return $this->cmsFallback($termsType);
        }

        return $this->render($termsType, $current, $versions, isCurrent: true);
    }

    public function version(string $type, string $version): Response
    {
        $termsType = TermsType::from($type);
        $versions = $this->publishedVersions($termsType);
        $shown = $versions->firstWhere('version', $version);

        abort_if($shown === null, 404);

        return $this->render($termsType, $shown, $versions, isCurrent: $shown->is($versions->first()));
    }

    /**
     * @return Collection<int, TermsVersion>
     */
    private function publishedVersions(TermsType $type)
    {
        return TermsVersion::query()->published()->where('type', $type)->orderByDesc('published_at')->orderByDesc('id')->get();
    }

    /**
     * @param  Collection<int, TermsVersion>  $versions
     */
    private function render(TermsType $type, TermsVersion $shown, $versions, bool $isCurrent): Response
    {
        seo()->title(__($type->label()).($isCurrent ? '' : ' — '.__('version :v', ['v' => $shown->version])))
            ->description($shown->body)
            ->noindex(! $isCurrent);

        return Inertia::render('Public/Legal', [
            'title' => __($type->label()),
            'body' => $shown->body,
            'version' => $shown->version,
            'publishedAt' => $shown->published_at?->toIso8601ZuluString(),
            'isCurrent' => $isCurrent,
            'currentUrl' => route('legal.show', $type->value),
            'history' => $versions->map(fn (TermsVersion $version) => [
                'version' => $version->version,
                'publishedAt' => $version->published_at?->toIso8601ZuluString(),
                'summary' => $version->summary,
                'url' => route('legal.version', [$type->value, $version->version]),
                'current' => $version->is($versions->first()),
            ])->values(),
        ]);
    }

    private function cmsFallback(TermsType $type): Response
    {
        $page = Page::query()->published()->where('slug', $type->value)->first();

        abort_if($page === null, 404);

        seo()->title($page->meta_title ?: $page->title)->description($page->meta_description ?: $page->body);

        return Inertia::render('Public/Legal', [
            'title' => $page->title,
            'body' => $page->body,
            'version' => null,
            'publishedAt' => $page->updated_at?->toIso8601ZuluString(),
            'isCurrent' => true,
            'currentUrl' => route('legal.show', $type->value),
            'history' => [],
        ]);
    }
}
