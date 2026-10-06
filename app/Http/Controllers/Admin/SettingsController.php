<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\BuildShowcase;
use App\Services\Gallery\GalleryCache;
use App\Services\Gallery\WinnersGallery;
use App\Settings\AnalyticsSettings;
use App\Settings\BillingSettings;
use App\Settings\BrandingSettings;
use App\Settings\GallerySettings;
use App\Settings\GeneralSettings;
use App\Settings\ModerationSettings;
use App\Settings\RetentionSettings;
use App\Settings\SeoSettings;
use App\Settings\WatermarkSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Site-wide settings (spatie/laravel-settings): general, SEO, branding, watermark
 * and analytics. Mail, storage and sitemap have their own controllers.
 */
class SettingsController extends Controller
{
    public function editGeneral(GeneralSettings $settings): View
    {
        return view('admin::settings.general', ['settings' => $settings, 'networks' => GeneralSettings::SOCIAL_NETWORKS]);
    }

    public function updateGeneral(Request $request, GeneralSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:200'],
            'support_email' => ['required', 'email', 'max:255'],
            'press_email' => ['nullable', 'email', 'max:255'],
            'social_links' => ['array'],
            'social_links.*' => ['nullable', 'url:https', 'max:255'],
        ]);

        $settings->site_name = $data['site_name'];
        $settings->tagline = $data['tagline'] ?? null;
        $settings->support_email = $data['support_email'];
        $settings->press_email = $data['press_email'] ?? null;
        $settings->social_links = array_intersect_key(
            array_filter($data['social_links'] ?? [], fn ($url) => filled($url)),
            GeneralSettings::SOCIAL_NETWORKS,
        );
        $settings->save();

        $this->log('general');

        return back()->with('status', 'General settings saved.');
    }

    public function editSeo(SeoSettings $settings): View
    {
        return view('admin::settings.seo', ['settings' => $settings]);
    }

    public function updateSeo(Request $request, SeoSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'title_suffix' => ['nullable', 'string', 'max:120'],
            'default_description' => ['nullable', 'string', 'max:300'],
            'default_og_image' => ['nullable', 'image', 'mimes:jpeg,png', 'max:5120'],
            'remove_default_og_image' => ['boolean'],
            'google_site_verification' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'bing_site_verification' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ], [
            '*.regex' => 'Paste only the token from the content attribute, not the whole meta tag.',
        ]);

        $settings->title_suffix = (string) ($data['title_suffix'] ?? '');
        $settings->default_description = $data['default_description'] ?? null;
        $settings->google_site_verification = $data['google_site_verification'] ?? null;
        $settings->bing_site_verification = $data['bing_site_verification'] ?? null;
        $settings->default_og_image = $this->replaceFile(
            $settings->default_og_image, $request->file('default_og_image'), $request->boolean('remove_default_og_image'), 'seo'
        );
        $settings->save();

        $this->log('seo');

        return back()->with('status', 'SEO settings saved.');
    }

    public function editBranding(BrandingSettings $settings): View
    {
        return view('admin::settings.branding', ['settings' => $settings]);
    }

    public function updateBranding(Request $request, BrandingSettings $settings): RedirectResponse
    {
        $hex = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];

        $data = $request->validate([
            // No SVG: it can carry scripts.
            'logo' => ['nullable', 'image', 'mimes:png,webp,jpeg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico', 'max:512'],
            'hero_image' => ['nullable', 'image', 'mimes:jpeg,webp', 'max:8192', 'dimensions:min_width=1600'],
            'remove_hero_image' => ['boolean'],
            'remove_logo' => ['boolean'],
            'remove_favicon' => ['boolean'],
            'primary_color' => $hex,
            'primary_dark_color' => $hex,
            'ink_color' => $hex,
        ]);

        $settings->logo = $this->replaceFile($settings->logo, $request->file('logo'), $request->boolean('remove_logo'), 'branding');
        $settings->favicon = $this->replaceFile($settings->favicon, $request->file('favicon'), $request->boolean('remove_favicon'), 'branding');
        $settings->hero_image = $this->replaceFile($settings->hero_image, $request->file('hero_image'), $request->boolean('remove_hero_image'), 'branding');
        $settings->primary_color = strtoupper($data['primary_color']);
        $settings->primary_dark_color = strtoupper($data['primary_dark_color']);
        $settings->ink_color = strtoupper($data['ink_color']);
        $settings->save();

        $this->log('branding');

        return back()->with('status', 'Branding saved.');
    }

    public function editWatermark(WatermarkSettings $settings): View
    {
        return view('admin::settings.watermark', ['settings' => $settings, 'positions' => WatermarkSettings::POSITIONS]);
    }

    public function updateWatermark(Request $request, WatermarkSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            // PNG keeps transparency; no SVG (scripts).
            'image' => ['nullable', 'image', 'mimes:png', 'max:2048'],
            'remove_image' => ['boolean'],
            'position' => ['required', Rule::in(array_keys(WatermarkSettings::POSITIONS))],
            'opacity' => ['required', 'integer', 'between:0,100'],
            'scale' => ['required', 'integer', 'between:5,60'],
        ]);

        $settings->image = $this->replaceFile($settings->image, $request->file('image'), $request->boolean('remove_image'), 'watermark');
        $settings->position = $data['position'];
        $settings->opacity = (int) $data['opacity'];
        $settings->scale = (int) $data['scale'];
        $settings->save();

        $this->log('watermark');

        return back()->with('status', 'Watermark saved. It applies to images processed from now on.');
    }

    public function editBilling(BillingSettings $settings): View
    {
        return view('admin::settings.billing', ['settings' => $settings]);
    }

    public function updateBilling(Request $request, BillingSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'organizer_name' => ['required', 'string', 'max:150'],
            'organizer_address' => ['required', 'string', 'max:500'],
            'organizer_email' => ['required', 'email', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:60'],
            'invoice_footer' => ['nullable', 'string', 'max:500'],
            'refund_window_days' => ['required', 'integer', 'between:0,365'],
        ]);

        $settings->organizer_name = $data['organizer_name'];
        $settings->organizer_address = $data['organizer_address'];
        $settings->organizer_email = $data['organizer_email'];
        $settings->tax_id = $data['tax_id'] ?? null;
        $settings->invoice_footer = $data['invoice_footer'] ?? null;
        $settings->refund_window_days = (int) $data['refund_window_days'];
        $settings->save();

        $this->log('billing');

        return back()->with('status', 'Billing settings saved. New invoices use them.');
    }

    public function editModeration(ModerationSettings $settings): View
    {
        return view('admin::settings.moderation', ['settings' => $settings]);
    }

    /**
     * One reason per line; blank lines are dropped.
     */
    public function updateModeration(Request $request, ModerationSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'reject_reasons' => ['nullable', 'string', 'max:5000'],
            'disqualify_reasons' => ['nullable', 'string', 'max:5000'],
        ]);

        $lines = fn (?string $text) => array_values(array_filter(array_map(
            fn (string $line) => mb_substr(trim($line), 0, 500),
            preg_split('/\R/', (string) $text) ?: [],
        ), fn (string $line) => $line !== ''));

        $settings->reject_reasons = $lines($data['reject_reasons'] ?? null);
        $settings->disqualify_reasons = $lines($data['disqualify_reasons'] ?? null);
        $settings->save();

        $this->log('moderation');

        return back()->with('status', 'Reason templates saved.');
    }

    public function editPrivacy(RetentionSettings $settings): View
    {
        return view('admin::settings.privacy', ['settings' => $settings]);
    }

    public function updatePrivacy(Request $request, RetentionSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'purge_originals_after_months' => ['nullable', 'integer', 'between:1,120'],
            'purge_logs_after_days' => ['nullable', 'integer', 'between:30,3650'],
        ]);

        $settings->purge_originals_after_months = isset($data['purge_originals_after_months']) ? (int) $data['purge_originals_after_months'] : null;
        $settings->purge_logs_after_days = isset($data['purge_logs_after_days']) ? (int) $data['purge_logs_after_days'] : null;
        $settings->save();

        $this->log('retention');

        return back()->with('status', 'Retention settings saved. They apply at the next daily run.');
    }

    public function editGallery(GallerySettings $settings): View
    {
        return view('admin::settings.gallery', ['settings' => $settings]);
    }

    /**
     * Winners gallery and press downloads (Phase 21). Changing which images are watermarked
     * or shown rebuilds the gallery images of the published editions in the background.
     */
    public function updateGallery(Request $request, GallerySettings $settings, WinnersGallery $gallery, GalleryCache $cache): RedirectResponse
    {
        $data = $request->validate([
            'winners_unwatermarked' => ['boolean'],
            'show_finalists' => ['boolean'],
            'press_access_days' => ['required', 'integer', 'between:1,365'],
            'press_link_minutes' => ['required', 'integer', 'between:5,1440'],
        ]);

        $rebuild = $settings->winners_unwatermarked !== (bool) ($data['winners_unwatermarked'] ?? false)
            || $settings->show_finalists !== (bool) ($data['show_finalists'] ?? false);

        $settings->winners_unwatermarked = (bool) ($data['winners_unwatermarked'] ?? false);
        $settings->show_finalists = (bool) ($data['show_finalists'] ?? false);
        $settings->press_access_days = (int) $data['press_access_days'];
        $settings->press_link_minutes = (int) $data['press_link_minutes'];
        $settings->save();
        $cache->flush();

        if ($rebuild) {
            $gallery->publishedEditions()->each(fn ($edition) => BuildShowcase::dispatch($edition));
        }

        $this->log('gallery');

        return back()->with('status', $rebuild ? 'Gallery settings saved. The gallery images are being rebuilt in the background.' : 'Gallery settings saved.');
    }

    public function editAnalytics(AnalyticsSettings $settings): View
    {
        return view('admin::settings.analytics', ['settings' => $settings]);
    }

    public function updateAnalytics(Request $request, AnalyticsSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'ga_measurement_id' => ['nullable', 'string', 'regex:/^G-[A-Z0-9]{4,20}$/'],
            'require_consent' => ['boolean'],
        ], [
            'ga_measurement_id.regex' => 'Use the GA4 measurement ID, e.g. G-AB12CD34EF.',
        ]);

        $settings->ga_measurement_id = $data['ga_measurement_id'] ?? null;
        $settings->require_consent = $request->boolean('require_consent');
        $settings->save();

        $this->log('analytics');

        return back()->with('status', 'Analytics settings saved.');
    }

    /**
     * Store a new upload on the public disk (deleting the old file), or remove it.
     */
    private function replaceFile(?string $current, ?UploadedFile $upload, bool $remove, string $directory): ?string
    {
        $disk = Storage::disk('public');

        if ($upload !== null || $remove) {
            if ($current !== null) {
                $disk->delete($current);
            }

            return $upload?->store($directory, 'public') ?: null;
        }

        return $current;
    }

    private function log(string $group): void
    {
        activity('settings')->event('updated')->withProperties(['group' => $group])->log("Updated {$group} settings");
    }
}
