<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Settings\MailSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * SMTP server settings, applied at runtime by App\Services\MailConfigurator.
 */
class MailSettingsController extends Controller
{
    public function edit(MailSettings $settings): View
    {
        return view('admin::settings.mail', [
            'settings' => $settings,
            'schemes' => MailSettings::SCHEMES,
            'envMailer' => config('mail.default'),
        ]);
    }

    public function update(Request $request, MailSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'use_custom' => ['boolean'],
            'host' => ['nullable', 'required_if_accepted:use_custom', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'scheme' => ['nullable', Rule::in(array_keys(MailSettings::SCHEMES))],
            'username' => ['nullable', 'string', 'max:255'],
            // Blank keeps the saved password; "forget_password" clears it.
            'password' => ['nullable', 'string', 'max:255'],
            'forget_password' => ['boolean'],
            'from_address' => ['nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:120'],
        ]);

        $settings->use_custom = $request->boolean('use_custom');
        $settings->host = $data['host'] ?? null;
        $settings->port = (int) $data['port'];
        $settings->scheme = ($data['scheme'] ?? '') ?: null;
        $settings->username = $data['username'] ?? null;
        $settings->from_address = $data['from_address'] ?? null;
        $settings->from_name = $data['from_name'] ?? null;

        if ($request->boolean('forget_password')) {
            $settings->password = null;
        } elseif (filled($data['password'] ?? null)) {
            $settings->password = $data['password'];
        }

        $settings->save();

        activity('settings')->event('updated')->withProperties(['group' => 'mail'])->log('Updated mail settings');

        return back()->with('status', 'Mail settings saved. Restart queue workers (php artisan queue:restart) so queued mail uses them.');
    }

    /**
     * Send a test message right away (not queued) so SMTP errors show up here.
     */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email', 'max:255']]);

        try {
            Mail::raw(
                'This is a test email from '.config('app.name').'. If you can read it, outgoing mail works.',
                fn ($message) => $message->to($data['to'])->subject('Test email from '.config('app.name')),
            );
        } catch (Throwable $e) {
            return back()->with('error', 'Sending failed: '.Str::limit($e->getMessage(), 300));
        }

        activity('settings')->event('mail-test')->withProperties(['to' => $data['to']])->log('Sent a test email');

        return back()->with('status', "Test email sent to {$data['to']}.");
    }
}
