<?php

namespace App\Http\Requests\Admin;

use App\Enums\VotingPool;
use App\Models\Edition;
use App\Models\PublicVotingRound;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A People's Choice round (Phase 22). Dates are entered in the edition's timezone.
 */
class VotingRoundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks voting.manage.
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $fallback = config('app.fallback_locale');
        /** @var Edition $edition */
        $edition = $this->route('edition');
        $round = $this->route('round');
        $roundId = $round instanceof PublicVotingRound ? $round->id : null;

        return [
            'name' => ['required', 'array'],
            "name.{$fallback}" => ['required', 'string', 'max:120'],
            'name.*' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'array'],
            'description.*' => ['nullable', 'string', 'max:2000'],
            'pool' => ['required', Rule::enum(VotingPool::class)],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
            'votes_per_voter' => ['required', 'integer', 'between:1,10'],
            'show_live_counts' => ['boolean'],
            'show_photographers' => ['boolean'],
            // A prize of this edition that no other vote decides.
            'prize_id' => ['nullable', 'integer',
                Rule::exists('prizes', 'id')->where('edition_id', $edition->id),
                Rule::unique('public_voting_rounds', 'prize_id')->ignore($roundId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prize_id.unique' => 'Another public vote already decides this prize.',
            'closes_at.after' => 'The vote must close after it opens.',
        ];
    }

    /**
     * The validated data with local times converted to UTC.
     *
     * @return array<string, mixed>
     */
    public function roundData(Edition $edition): array
    {
        $data = $this->validated();

        foreach (['opens_at', 'closes_at'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? CarbonImmutable::parse($data[$field], $edition->timezone)->utc() : null;
        }

        $data['show_live_counts'] = $this->boolean('show_live_counts');
        $data['show_photographers'] = $this->boolean('show_photographers');
        $data['name'] = array_filter((array) $data['name'], 'filled');
        $data['description'] = array_filter((array) ($data['description'] ?? []), 'filled');

        return $data;
    }
}
