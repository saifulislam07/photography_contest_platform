<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Operations\BackupStatus;
use App\Services\Operations\HealthCheck;
use App\Services\Operations\SiteBanner;
use App\Services\Payments\GatewayManager;
use App\Settings\OperationsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Kill switches for deadline night (Phase 20): pause payment methods during a gateway
 * outage, show a site-wide banner, and see the health checks behind /health.
 */
class OperationsController extends Controller
{
    public function edit(OperationsSettings $settings, GatewayManager $gateways, HealthCheck $health, BackupStatus $backups): View
    {
        return view('admin::operations.edit', [
            'settings' => $settings,
            'gateways' => $gateways->enabled(),
            'health' => $health->run(),
            'backups' => $backups->summary(),
            'levels' => OperationsSettings::BANNER_LEVELS,
        ]);
    }

    public function updatePayments(Request $request, OperationsSettings $settings, GatewayManager $gateways): RedirectResponse
    {
        $data = $request->validate([
            'paused' => ['array'],
            'paused.*' => ['string', Rule::in(array_keys($gateways->enabled()))],
        ]);

        $before = $settings->paused_gateways;
        $settings->paused_gateways = array_values(array_unique($data['paused'] ?? []));
        $settings->save();

        activity('operations')->event('updated')
            ->withProperties(['paused_gateways' => ['old' => $before, 'new' => $settings->paused_gateways]])
            ->log('Changed paused payment methods');

        return back()->with('status', $settings->paused_gateways === []
            ? 'All payment methods are offered at checkout.'
            : 'Paused at checkout: '.implode(', ', $settings->paused_gateways).'. Started payments are still verified.');
    }

    public function updateBanner(Request $request, OperationsSettings $settings, SiteBanner $banner): RedirectResponse
    {
        $data = $request->validate([
            'banner_enabled' => ['boolean'],
            'banner_message' => ['nullable', 'required_if_accepted:banner_enabled', 'string', 'max:300'],
            'banner_level' => ['required', Rule::in(array_keys(OperationsSettings::BANNER_LEVELS))],
            // A path on this site (/fees-and-deadlines) or a full https:// address.
            'banner_link_url' => ['nullable', 'string', 'max:500', 'regex:#^(/(?!/)|https?://)#'],
            'banner_link_label' => ['nullable', 'string', 'max:60'],
            'banner_ends_at' => ['nullable', 'date'],
        ]);

        $settings->banner_enabled = (bool) ($data['banner_enabled'] ?? false);
        $settings->banner_message = $data['banner_message'] ?? null;
        $settings->banner_level = $data['banner_level'];
        $settings->banner_link_url = $data['banner_link_url'] ?? null;
        $settings->banner_link_label = $data['banner_link_label'] ?? null;
        // Entered in UTC (datetime-local); stored as ISO 8601.
        $settings->banner_ends_at = filled($data['banner_ends_at'] ?? null)
            ? CarbonImmutable::parse($data['banner_ends_at'], 'UTC')->toIso8601ZuluString()
            : null;
        $settings->save();
        $banner->forget();

        activity('operations')->event('updated')
            ->withProperties([
                'banner_enabled' => $settings->banner_enabled,
                'banner_level' => $settings->banner_level,
                'banner_message' => $settings->banner_message,
                'banner_ends_at' => $settings->banner_ends_at,
            ])
            ->log($settings->banner_enabled ? 'Updated the site banner' : 'Turned the site banner off');

        return back()->with('status', $settings->bannerVisible() ? 'The banner is showing on the site.' : 'The banner is off.');
    }
}
