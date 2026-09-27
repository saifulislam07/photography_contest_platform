<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SitemapStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Artisan;

/**
 * sitemap.xml status and a manual rebuild (it is also rebuilt nightly).
 */
class SitemapController extends Controller
{
    public function show(SitemapStatus $sitemap): View
    {
        return view('admin::settings.sitemap', ['sitemap' => $sitemap]);
    }

    public function regenerate(SitemapStatus $sitemap): RedirectResponse
    {
        $exitCode = Artisan::call('sitemap:generate', ['--path' => $sitemap->path()]);

        if ($exitCode !== 0) {
            return back()->with('error', 'The sitemap could not be generated. Check the application log.');
        }

        activity('settings')->event('sitemap-regenerated')->log('Regenerated sitemap.xml');

        return back()->with('status', "Sitemap regenerated with {$sitemap->urlCount()} URLs.");
    }
}
