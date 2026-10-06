@extends('admin::layouts.app')

@section('title', $definition->name)

@section('content')
    @php($locales = config('contest.locales'))
    @php($defaultLocale = array_key_first($locales))
    @php($canUpdate = auth()->user()->can('emails.update'))
    {{-- Braces split so Blade does not read them as an echo. --}}
    @php($placeholder = fn (string $name) => '{'.'{'.$name.'}'.'}')

    @include('admin::emails.partials.tabs')

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('admin.emails.templates.index') }}" class="text-sm text-gray-500 hover:text-ink">← All templates</a>
            <p class="mt-1 max-w-2xl text-sm text-gray-600">{{ $definition->description }}</p>
        </div>
        <div class="flex items-center gap-2">
            <x-admin::badge :tone="$template->category->isTransactional() ? 'blue' : 'violet'">{{ $template->category->label() }}</x-admin::badge>
            <code class="rounded bg-gray-100 px-2 py-0.5 font-mono text-xs text-gray-600">{{ $template->key }}</code>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.emails.templates.update', $template) }}" id="template-form"
          data-preview-url="{{ route('admin.emails.templates.preview', $template) }}"
          class="grid gap-6 xl:grid-cols-2">
        @csrf
        @method('PUT')

        <div class="space-y-6">
            @foreach ($locales as $locale => $localeName)
                <x-admin::card :title="count($locales) > 1 ? 'Text — '.$localeName : 'Text'"
                    :description="$locale === $defaultLocale ? null : 'Leave empty to send the '.$locales[$defaultLocale].' text.'">
                    <div class="space-y-4" data-locale="{{ $locale }}">
                        <x-admin::input :name="'subject['.$locale.']'" label="Subject" :value="$template->getTranslation('subject', $locale, false)"
                            maxlength="255" data-template-field :required="$locale === $defaultLocale" :disabled="! $canUpdate" />
                        <x-admin::textarea :name="'body['.$locale.']'" label="Body (Markdown)" rows="16"
                            :value="$template->getTranslation('body', $locale, false)" data-template-field :disabled="! $canUpdate" />
                    </div>
                </x-admin::card>
            @endforeach

            <x-admin::card title="Variables" description="Click to insert at the cursor. Values are escaped — they can never add links, formatting or HTML.">
                <div class="flex flex-wrap gap-2">
                    @foreach ($variables as $name => $sample)
                        <button type="button" data-insert-variable="{{ $name }}" title="Sample: {{ $sample }}"
                                class="rounded-md border border-gray-200 bg-gray-50 px-2 py-1 font-mono text-xs text-gray-700 transition hover:border-accent hover:text-accent">{{ $placeholder($name) }}</button>
                    @endforeach
                </div>
                <div class="mt-4 space-y-1 text-xs text-gray-500">
                    <p><span class="font-medium text-gray-700">Button:</span> <code class="font-mono">[button url="@{{order_url}}"]View your order[/button]</code></p>
                    <p><span class="font-medium text-gray-700">Highlight box:</span> <code class="font-mono">[panel]Text[/panel]</code></p>
                    <p><span class="font-medium text-gray-700">Markdown:</span> <code class="font-mono"># Heading</code>, <code class="font-mono">**bold**</code>, <code class="font-mono">[link](https://…)</code>, <code class="font-mono">- list</code></p>
                </div>
            </x-admin::card>

            @unless ($template->category->isTransactional())
                <x-admin::card title="Sending">
                    <x-admin::checkbox name="is_active" label="Send this email" :checked="$template->is_active"
                        hint="When off, the platform skips this email completely (it shows as “Template off” in the delivery log)." />
                </x-admin::card>
            @endunless

            @if ($canUpdate)
                <div class="flex flex-wrap gap-3">
                    <x-admin::button icon="check">Save template</x-admin::button>
                    <x-admin::button variant="secondary" icon="mail" formaction="{{ route('admin.emails.templates.test', $template) }}" formmethod="POST">Send test to me</x-admin::button>
                </div>
            @endif
        </div>

        <div class="xl:sticky xl:top-20 xl:self-start">
            <x-admin::card title="Preview" :flush="true" description="Sample data, as recipients will see it.">
                <x-slot:actions>
                    @if (count($locales) > 1)
                        <select id="preview-locale" class="rounded-lg border border-gray-300 bg-white px-2 py-1 text-sm" aria-label="Preview language">
                            @foreach ($locales as $locale => $localeName)
                                <option value="{{ $locale }}">{{ $localeName }}</option>
                            @endforeach
                        </select>
                    @endif
                </x-slot:actions>
                <div class="border-b border-line bg-gray-50 px-5 py-3 text-sm">
                    <span class="text-gray-500">Subject:</span> <span id="preview-subject" class="font-medium"></span>
                </div>
                <p id="preview-warning" class="hidden border-b border-amber-200 bg-amber-50 px-5 py-2 text-xs text-amber-900"></p>
                <iframe id="preview-frame" title="Email preview" class="block h-[720px] w-full bg-white" sandbox=""></iframe>
            </x-admin::card>
        </div>
    </form>

    @if ($canUpdate)
        <form method="POST" action="{{ route('admin.emails.templates.reset', $template) }}" class="mt-8"
              data-confirm="Replace the text with the built-in version? Your changes to this template are lost.">
            @csrf
            <x-admin::button variant="danger-outline" size="sm">Reset to built-in text</x-admin::button>
        </form>
    @endif
@endsection

@push('scripts')
    <script @nonce>
        (() => {
            const form = document.getElementById('template-form');
            const frame = document.getElementById('preview-frame');
            const subjectEl = document.getElementById('preview-subject');
            const warning = document.getElementById('preview-warning');
            const localeSelect = document.getElementById('preview-locale');
            const defaultLocale = @json($defaultLocale);
            const placeholder = (name) => '{'.repeat(2) + name + '}'.repeat(2);
            let lastField = null;
            let timer = null;
            let seq = 0;

            const field = (name, locale) => form.querySelector(`[name="${name}[${locale}]"]`);

            async function refresh() {
                const locale = localeSelect?.value ?? defaultLocale;
                const pick = (name) => field(name, locale)?.value || field(name, defaultLocale)?.value || '';
                const current = ++seq;

                try {
                    const response = await fetch(form.dataset.previewUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                        },
                        body: JSON.stringify({ locale, subject: pick('subject'), body: pick('body') }),
                    });
                    if (!response.ok || current !== seq) return;
                    const data = await response.json();
                    subjectEl.textContent = data.subject;
                    frame.srcdoc = data.html;
                    warning.classList.toggle('hidden', data.unknown.length === 0);
                    warning.textContent = data.unknown.length ? `Unknown variables (render as nothing): ${data.unknown.map(placeholder).join(', ')}` : '';
                } catch (e) {
                    // Keep the last good preview.
                }
            }

            const schedule = () => { clearTimeout(timer); timer = setTimeout(refresh, 350); };

            form.querySelectorAll('[data-template-field]').forEach((el) => {
                el.addEventListener('input', schedule);
                el.addEventListener('focus', () => { lastField = el; });
            });
            localeSelect?.addEventListener('change', refresh);

            form.querySelectorAll('[data-insert-variable]').forEach((button) => {
                button.addEventListener('click', () => {
                    const target = lastField ?? field('body', defaultLocale);
                    if (!target || target.disabled) return;
                    const token = placeholder(button.dataset.insertVariable);
                    const start = target.selectionStart ?? target.value.length;
                    const end = target.selectionEnd ?? start;
                    target.setRangeText(token, start, end, 'end');
                    target.focus();
                    schedule();
                });
            });

            refresh();
        })();
    </script>
@endpush
