<?php

namespace App\Data;

/**
 * Per-edition settings stored as JSON on editions.settings.
 * Later phases add their fields here (with defaults, so old rows still load).
 */
final readonly class EditionSettings
{
    public function __construct(
        // Phase 9: metadata of submitted entries stays editable until the edition closes.
        public bool $entriesEditableAfterSubmission = false,
        // Phase 14: minimum entrant age (null = no minimum).
        public ?int $minimumAge = null,
        // Phase 14: age range (inclusive) accepted by youth categories.
        public int $youthMinAge = 12,
        public int $youthMaxAge = 17,
        // Phase 18: show judges' scores in personal results emails.
        public bool $showScoresInResults = false,
        // Phase 18: issue participation certificates.
        public bool $participationCertificates = false,
        // Phase 10: entrants may pay in another supported currency than the one for their country.
        public bool $allowCurrencySwitch = false,
        // Phase 18: one entry may hold several awards (e.g. category winner + sponsor award).
        public bool $allowMultipleAwards = false,
    ) {
        //
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            entriesEditableAfterSubmission: (bool) ($data['entries_editable_after_submission'] ?? false),
            minimumAge: isset($data['minimum_age']) && $data['minimum_age'] !== '' ? (int) $data['minimum_age'] : null,
            youthMinAge: isset($data['youth_min_age']) && $data['youth_min_age'] !== '' ? (int) $data['youth_min_age'] : 12,
            youthMaxAge: isset($data['youth_max_age']) && $data['youth_max_age'] !== '' ? (int) $data['youth_max_age'] : 17,
            showScoresInResults: (bool) ($data['show_scores_in_results'] ?? false),
            participationCertificates: (bool) ($data['participation_certificates'] ?? false),
            allowCurrencySwitch: (bool) ($data['allow_currency_switch'] ?? false),
            allowMultipleAwards: (bool) ($data['allow_multiple_awards'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'entries_editable_after_submission' => $this->entriesEditableAfterSubmission,
            'minimum_age' => $this->minimumAge,
            'youth_min_age' => $this->youthMinAge,
            'youth_max_age' => $this->youthMaxAge,
            'show_scores_in_results' => $this->showScoresInResults,
            'participation_certificates' => $this->participationCertificates,
            'allow_currency_switch' => $this->allowCurrencySwitch,
            'allow_multiple_awards' => $this->allowMultipleAwards,
        ];
    }
}
