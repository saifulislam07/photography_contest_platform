@extends('admin::layouts.app')

@section('title', 'Certificates')

@section('content')
    @include('admin::results.partials.tabs')

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ($types as $certType)
            @php($designedTemplate = $designed[$certType->value] ?? null)
            <a href="{{ route('admin.editions.results.certificates.template', [$edition, $certType->value]) }}"
               class="group rounded-xl border border-line bg-white p-4 shadow-xs transition hover:border-accent/40">
                <p class="text-sm font-semibold group-hover:text-accent">{{ $certType->label() }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ $designedTemplate ? 'Custom design' : 'Default design' }}</p>
                <p class="mt-3 text-2xl font-semibold tabular-nums">{{ number_format($issued[$certType->value] ?? 0) }}</p>
                <p class="text-xs text-gray-500">issued</p>
                @if ($certType->value === 'participation' && ! $edition->settings->participationCertificates)
                    <p class="mt-2 text-xs text-amber-700">Off for this edition</p>
                @endif
            </a>
        @endforeach
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-2xl text-sm text-gray-600">
            Each certificate carries a QR code to its public check page (<span class="font-mono">/verify/…</span>).
            They are generated in the background after publishing — shortlist and up@if ($edition->settings->participationCertificates), plus participation@endif.
        </p>
        @can('results.manage')
            @if ($edition->resultsArePublished())
                <form method="POST" action="{{ route('admin.editions.results.certificates.generate', $edition) }}" data-confirm="Regenerate every certificate with the current designs? Codes stay the same.">
                    @csrf
                    <x-admin::button variant="secondary" icon="terms">Regenerate all</x-admin::button>
                </form>
            @endif
        @endcan
    </div>

    <x-admin::card :flush="true">
        @if ($certificates->isEmpty())
            <x-admin::empty icon="terms" title="No certificates issued yet" :text="$edition->resultsArePublished() ? 'They are being generated — refresh in a minute.' : 'Certificates are issued when the results are published.'" />
        @else
            <table class="text-sm">
                <thead><tr><th>Code</th><th>Recipient</th><th>Entry</th><th>Type</th><th>Issued</th><th></th></tr></thead>
                <tbody>
                    @foreach ($certificates as $certificate)
                        <tr>
                            <td class="font-mono text-xs"><a href="{{ $certificate->verifyUrl() }}" target="_blank" class="hover:text-accent">{{ $certificate->code }}</a></td>
                            <td>{{ $certificate->recipient_name }}</td>
                            <td><span class="font-mono text-xs text-gray-500">{{ $certificate->entry->code }}</span> {{ \Illuminate\Support\Str::limit((string) $certificate->entry_title, 40) }}</td>
                            <td>
                                <x-admin::badge tone="gray">{{ $certificate->type->label() }}</x-admin::badge>
                                @if ($certificate->revoked_at)<x-admin::badge tone="red">Revoked</x-admin::badge>@endif
                            </td>
                            <td class="text-xs text-gray-500">{{ $edition->toLocal($certificate->issued_at)->format('j M Y') }}</td>
                            <td class="text-right">
                                @if ($certificate->pdf_path)
                                    <a href="{{ route('admin.editions.results.certificates.download', [$edition, $certificate]) }}" class="text-sm font-medium text-accent hover:underline">PDF</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($certificates->hasPages())<div class="border-t border-line px-5 py-3">{{ $certificates->links() }}</div>@endif
        @endif
    </x-admin::card>
@endsection
