@extends('admin::layouts.app')

@section('title', 'Recovery codes')

@section('breadcrumb')
    <a href="{{ route('admin.profile') }}" class="hover:text-ink">My profile</a> / Recovery codes
@endsection

@section('content')
    <x-admin::card title="Recovery codes" description="Each code lets you log in once without your phone. Keep them somewhere safe, such as a password manager." class="max-w-2xl">
        <ul class="grid grid-cols-1 gap-2 rounded-lg bg-gray-50 p-4 font-mono text-sm sm:grid-cols-2">
            @foreach ($codes as $code)
                <li class="select-all">{{ $code }}</li>
            @endforeach
        </ul>

        <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}" class="mt-5"
              data-confirm="Generate new recovery codes? The current codes will stop working." data-confirm-button="Generate new codes">
            @csrf
            <x-admin::button variant="secondary">Generate new codes</x-admin::button>
        </form>
    </x-admin::card>
@endsection
