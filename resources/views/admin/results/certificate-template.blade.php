@extends('admin::layouts.app')

@section('title', $template->type->label().' certificate')

@section('content')
    @include('admin::results.partials.tabs')

    @php($layout = $template->positions())
    @php($signatures = array_pad((array) $template->signatures, 3, []))
    @php($canEdit = auth()->user()?->can('results.manage'))

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('admin.editions.results.certificates', $edition) }}" class="text-sm text-gray-500 hover:text-ink">← Certificates</a>
            <h2 class="mt-1 text-xl font-semibold">{{ $template->type->label() }} certificate</h2>
            <p class="text-sm text-gray-500">{{ $template->exists ? 'Custom design' : 'Default design — save to customise' }}</p>
        </div>
        <x-admin::button variant="secondary" icon="eye" :href="route('admin.editions.results.certificates.preview', [$edition, $template->type->value])" target="_blank">Open preview</x-admin::button>
    </div>

    <div class="grid gap-6 2xl:grid-cols-5">
        <form method="POST" action="{{ route('admin.editions.results.certificates.template.update', [$edition, $template->type->value]) }}" enctype="multipart/form-data" class="space-y-6 2xl:col-span-2">
            @csrf @method('PUT')
            <fieldset @disabled(! $canEdit) class="space-y-6">
                <x-admin::card title="Text">
                    <div class="space-y-4">
                        <x-admin::input name="heading" label="Heading" :value="old('heading', $template->heading)" maxlength="120" required />
                        <x-admin::textarea name="body" label="Body" rows="4" :value="old('body', $template->body)" class="font-sans" maxlength="1000"
                            :hint="'Variables: '.implode(', ', array_map(fn ($v) => str_repeat('{', 2).$v.str_repeat('}', 2), $variables))" />
                    </div>
                </x-admin::card>

                <x-admin::card title="Look">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin::select name="orientation" label="Page" :value="$template->orientation" :options="['landscape' => 'A4 landscape', 'portrait' => 'A4 portrait']" />
                        <x-admin::select name="font" label="Font" :value="$template->font" :options="array_combine($fonts, array_map('ucfirst', $fonts))" />
                        <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Text colour</span>
                            <input type="color" name="text_color" value="{{ $template->text_color }}" class="h-10 w-full rounded-lg border border-gray-300"></label>
                        <label class="text-sm"><span class="mb-1 block font-medium text-gray-700">Accent colour (frame, rules)</span>
                            <input type="color" name="accent_color" value="{{ $template->accent_color }}" class="h-10 w-full rounded-lg border border-gray-300"></label>
                    </div>
                    <div class="mt-4 space-y-2">
                        <label class="block text-sm"><span class="mb-1 block font-medium text-gray-700">Background image (full page, PNG/JPG, replaces the frame)</span>
                            <input type="file" name="background" accept="image/png,image/jpeg" class="block w-full text-sm"></label>
                        @if ($template->background_path)
                            <x-admin::checkbox name="remove_background" label="Remove the current background" />
                        @endif
                        @error('background')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                </x-admin::card>

                <x-admin::card title="Positions" description="Distances from the top of the page in mm; sizes in pt (QR in mm).">
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach (['heading_top' => 'Heading', 'heading_size' => 'Heading size', 'name_top' => 'Name', 'name_size' => 'Name size', 'body_top' => 'Body', 'body_size' => 'Body size', 'signatures_top' => 'Signatures', 'qr_size' => 'QR size'] as $key => $label)
                            <x-admin::input :name="'layout['.$key.']'" :label="$label" type="number" step="0.5" min="4" max="280" :value="old('layout.'.$key, $layout[$key])" />
                        @endforeach
                    </div>
                </x-admin::card>

                <x-admin::card title="Signatures" description="Up to three, side by side. A transparent PNG of each signature looks best.">
                    <div class="space-y-5">
                        @foreach ($signatures as $i => $signature)
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-admin::input :name="'signatures['.$i.'][name]'" label="Name" :value="$signature['name'] ?? ''" maxlength="80" />
                                <x-admin::input :name="'signatures['.$i.'][title]'" label="Title" :value="$signature['title'] ?? ''" maxlength="120" />
                                <label class="text-sm sm:col-span-2"><span class="mb-1 block font-medium text-gray-700">Signature image</span>
                                    <input type="file" name="signatures[{{ $i }}][image]" accept="image/png,image/jpeg" class="block w-full text-sm"></label>
                                @if (! empty($signature['image_path']))
                                    <div class="flex items-center gap-3 sm:col-span-2">
                                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($signature['image_path']) }}" alt="" class="h-10 rounded border border-gray-200 bg-white p-1">
                                        <x-admin::checkbox :name="'signatures['.$i.'][remove_image]'" label="Remove image" />
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-admin::card>

                @if ($canEdit)
                    <x-admin::button>Save design</x-admin::button>
                @endif
            </fieldset>
        </form>

        <div class="2xl:col-span-3">
            <x-admin::card title="Preview" :flush="true" description="The saved design with sample data. Save to refresh; “Open preview” shows the real PDF.">
                <iframe src="{{ route('admin.editions.results.certificates.preview', [$edition, $template->type->value, 'as' => 'html']) }}"
                        title="Certificate preview" @class(['block w-full bg-gray-100', 'aspect-[297/210]' => $template->orientation !== 'portrait', 'aspect-[210/297]' => $template->orientation === 'portrait'])></iframe>
            </x-admin::card>
        </div>
    </div>
@endsection
