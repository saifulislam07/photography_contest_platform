<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Emails\ResetEmailTemplate;
use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use App\Http\Controllers\Controller;
use App\Mail\TemplateMail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Services\Mail\TemplateCatalog;
use App\Services\Mail\TemplateRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * Admin → Emails → Templates: edit subject and body per locale with a live
 * preview on sample data, send a test to yourself, reset to the built-in text.
 */
class EmailTemplateController extends Controller
{
    public function __construct(
        private readonly TemplateCatalog $catalog,
        private readonly TemplateRenderer $renderer,
    ) {
        //
    }

    public function index(): View
    {
        $templates = EmailTemplate::query()->orderBy('key')->get()
            ->filter(fn (EmailTemplate $template) => $this->catalog->has($template->key));

        $sent = EmailLog::query()
            ->where('status', EmailStatus::Sent)
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('template_key, count(*) as total')
            ->groupBy('template_key')
            ->pluck('total', 'template_key');

        return view('admin::emails.templates.index', [
            'groups' => collect(EmailCategory::cases())
                ->mapWithKeys(fn (EmailCategory $category) => [$category->label() => $templates->filter(fn (EmailTemplate $template) => $template->category === $category)->values()])
                ->filter(fn ($group) => $group->isNotEmpty()),
            'catalog' => $this->catalog,
            'sent' => $sent,
            'missing' => count($this->catalog->all()) - $templates->count(),
        ]);
    }

    public function edit(EmailTemplate $template): View
    {
        abort_unless($this->catalog->has($template->key), 404);

        return view('admin::emails.templates.edit', [
            'template' => $template,
            'definition' => $this->catalog->get($template->key),
            'variables' => $this->catalog->sampleData($template->key),
        ]);
    }

    public function update(Request $request, EmailTemplate $template): RedirectResponse
    {
        $data = $this->validated($request, $template);

        foreach (array_keys(config('contest.locales')) as $locale) {
            $template->setTranslation('subject', $locale, (string) ($data['subject'][$locale] ?? ''));
            $template->setTranslation('body', $locale, (string) ($data['body'][$locale] ?? ''));
        }

        if (! $template->category->isTransactional()) {
            $template->is_active = $request->boolean('is_active');
        }

        $template->save();

        return redirect()->route('admin.emails.templates.edit', $template)->with('status', 'Template saved.');
    }

    /**
     * The unsaved form rendered with sample data, for the preview pane.
     */
    public function preview(Request $request, EmailTemplate $template): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['nullable', 'string'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
        ]);

        // A sample recipient, so optional categories show their unsubscribe footer.
        $mail = $this->draftMail($template, (string) ($data['subject'] ?? ''), (string) ($data['body'] ?? ''))->to('recipient@example.com');

        return response()->json([
            'subject' => $mail->rendered()->subject,
            'html' => (string) $mail->render(),
            'unknown' => $this->renderer->unknownVariables(($data['subject'] ?? '').' '.($data['body'] ?? ''), array_keys($this->catalog->sampleData($template->key))),
        ]);
    }

    /**
     * Sends the form as it is now (default locale) to the signed-in admin.
     */
    public function test(Request $request, EmailTemplate $template): RedirectResponse
    {
        $data = $this->validated($request, $template);
        $locale = (string) array_key_first(config('contest.locales'));
        $mail = $this->draftMail($template, '[Test] '.$data['subject'][$locale], (string) $data['body'][$locale]);

        try {
            Mail::to($request->user())->sendNow($mail);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'The test email could not be sent: '.$e->getMessage());
        }

        return back()->withInput()->with('status', 'Test email sent to '.$request->user()?->email.'.');
    }

    public function reset(EmailTemplate $template, ResetEmailTemplate $reset): RedirectResponse
    {
        abort_unless($this->catalog->has($template->key), 404);

        $reset->handle($template);

        return redirect()->route('admin.emails.templates.edit', $template)->with('status', 'Built-in text restored.');
    }

    private function draftMail(EmailTemplate $template, string $subject, string $body): TemplateMail
    {
        abort_unless($this->catalog->has($template->key), 404);

        return (new TemplateMail($template->key, $this->catalog->sampleData($template->key)))->asDraft($subject, $body);
    }

    /**
     * Subject and body are required in the default locale; placeholders must be
     * variables this template knows.
     *
     * @return array{subject: array<string, string|null>, body: array<string, string|null>}
     */
    private function validated(Request $request, EmailTemplate $template): array
    {
        $default = (string) array_key_first(config('contest.locales'));
        $known = array_keys($this->catalog->sampleData($template->key));

        $validator = validator($request->all(), [
            'subject' => ['required', 'array'],
            "subject.{$default}" => ['required', 'string', 'max:255'],
            'subject.*' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'array'],
            "body.{$default}" => ['required', 'string', 'max:20000'],
            'body.*' => ['nullable', 'string', 'max:20000'],
        ], [], [
            "subject.{$default}" => 'subject',
            "body.{$default}" => 'body',
        ]);

        $validator->after(function (Validator $validator) use ($request, $known) {
            foreach (['subject', 'body'] as $field) {
                foreach ((array) $request->input($field, []) as $locale => $text) {
                    $unknown = $this->renderer->unknownVariables((string) $text, $known);

                    if ($unknown !== []) {
                        $validator->errors()->add("{$field}.{$locale}", 'Unknown variable: {{'.implode('}}, {{', $unknown).'}}');
                    }
                }
            }
        });

        /** @var array{subject: array<string, string|null>, body: array<string, string|null>} */
        return $validator->validate();
    }
}
