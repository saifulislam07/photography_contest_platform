@extends('admin::layouts.app')

@section('title', 'Settings')

@section('content')
    @include('admin::settings.partials.tabs')

    <form method="POST" action="{{ route('admin.settings.privacy.update') }}" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-admin::card title="Data retention" description="Applied every night by privacy:retention. Leave a field empty to keep data forever. What is kept and why: docs/privacy-data-map.md.">
            <div class="grid gap-4 md:grid-cols-2">
                <x-admin::input name="purge_originals_after_months" label="Delete original files of non-selected entries after (months)" type="number" min="1" max="120"
                    :value="$settings->purge_originals_after_months"
                    hint="Counted from the start of an edition's results. Thumbnails and previews stay; submitted entries are kept until awards exist (Phase 18)." />
                <x-admin::input name="purge_logs_after_days" label="Delete activity, email and cookie-consent logs after (days)" type="number" min="30" max="3650"
                    :value="$settings->purge_logs_after_days"
                    hint="Keep at least as long as you may need an audit trail." />
            </div>
        </x-admin::card>

        <x-admin::card title="Fixed rules">
            <ul class="list-disc space-y-1 pl-5 text-sm text-gray-600">
                <li>Account deletions run {{ \App\Models\PrivacyRequest::GRACE_DAYS }} days after the request; users can cancel until then.</li>
                <li>Data exports can be downloaded for {{ \App\Models\PrivacyRequest::EXPORT_DAYS }} days, then the file is deleted.</li>
                <li>Cookie choices are asked again after {{ \App\Services\Privacy\CookieConsentManager::LIFETIME_DAYS }} days.</li>
            </ul>
        </x-admin::card>

        @can('settings.update')
            <x-admin::button icon="check">Save</x-admin::button>
        @endcan
    </form>
@endsection
