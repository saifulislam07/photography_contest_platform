<?php

namespace App\Enums;

/**
 * What an entrant may be asked to send to prove an entry.
 */
enum VerificationItem: string
{
    case OriginalFile = 'original_file';
    case RawFile = 'raw_file';
    case UneditedSequence = 'unedited_sequence';
    case ModelRelease = 'model_release';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::OriginalFile => 'Original, unedited file',
            self::RawFile => 'RAW file',
            self::UneditedSequence => 'Frames shot before and after',
            self::ModelRelease => 'Model or property release',
            self::Other => 'Other (see the message)',
        };
    }
}
