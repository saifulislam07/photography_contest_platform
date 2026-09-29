<?php

namespace App\Enums;

enum CertificateType: string
{
    case Participation = 'participation';
    case Shortlist = 'shortlist';
    case Finalist = 'finalist';
    case HonorableMention = 'honorable_mention';
    case Winner = 'winner';

    public function label(): string
    {
        return match ($this) {
            self::Participation => 'Participation',
            self::Shortlist => 'Shortlist',
            self::Finalist => 'Finalist',
            self::HonorableMention => 'Honorable mention',
            self::Winner => 'Winner',
        };
    }

    public function defaultHeading(): string
    {
        return match ($this) {
            self::Participation => 'Certificate of Participation',
            self::Shortlist => 'Certificate of Merit',
            self::Finalist => 'Finalist Certificate',
            self::HonorableMention => 'Honorable Mention',
            self::Winner => 'Certificate of Excellence',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::Participation => 'This certifies that {{name}} took part in {{edition}} with the photograph “{{entry_title}}”.',
            self::Shortlist => 'This certifies that the photograph “{{entry_title}}” by {{name}} was shortlisted by the jury of {{edition}} in the category {{category}}.',
            self::Finalist => 'This certifies that the photograph “{{entry_title}}” by {{name}} was selected as a finalist of {{edition}} in the category {{category}}.',
            self::HonorableMention => 'This certifies that the photograph “{{entry_title}}” by {{name}} received an Honorable Mention — {{award}} — at {{edition}}.',
            self::Winner => 'This certifies that the photograph “{{entry_title}}” by {{name}} was awarded {{award}} at {{edition}}.',
        };
    }
}
