<?php

namespace App\Http\Requests\Admin;

use App\Enums\CampaignSegment;
use App\Mail\CampaignMail;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\TemplateRenderer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A newsletter campaign (Phase 24). Placeholders must be ones a campaign knows.
 */
class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks marketing.manage.
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'segment' => ['required', Rule::enum(CampaignSegment::class)],
            'countries' => ['exclude_unless:segment,country', 'required', 'array', 'min:1'],
            'countries.*' => ['string', Rule::in(array_keys((array) config('countries')))],
            'categories' => ['exclude_unless:segment,category', 'required', 'array', 'min:1'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $known = [...CampaignMail::VARIABLES, 'unsubscribe_url', ...array_keys(app(EmailTemplates::class)->globals())];

            foreach (['subject', 'body'] as $field) {
                $unknown = app(TemplateRenderer::class)->unknownVariables((string) $this->input($field), $known);

                if ($unknown !== []) {
                    $validator->errors()->add($field, 'Unknown placeholder: {{'.implode('}}, {{', $unknown).'}}. You can use {{'.implode('}}, {{', $known).'}}.');
                }
            }
        }];
    }

    /**
     * @return array{name: string, subject: string, body: string, segment: string, segment_options: array<string, list<int|string>>|null}
     */
    public function campaignData(): array
    {
        $data = $this->validated();
        $options = array_filter([
            'countries' => isset($data['countries']) ? array_values(array_map('strval', $data['countries'])) : null,
            'categories' => isset($data['categories']) ? array_values(array_map('intval', $data['categories'])) : null,
        ]);

        return [
            'name' => (string) $data['name'],
            'subject' => (string) $data['subject'],
            'body' => (string) $data['body'],
            'segment' => (string) $data['segment'],
            'segment_options' => $options === [] ? null : $options,
        ];
    }
}
