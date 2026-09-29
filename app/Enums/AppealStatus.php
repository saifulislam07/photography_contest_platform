<?php

namespace App\Enums;

enum AppealStatus: string
{
    case Pending = 'pending';
    case Upheld = 'upheld';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for a decision',
            self::Upheld => 'Upheld — entry restored',
            self::Rejected => 'Rejected',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Upheld => 'green',
            self::Rejected => 'red',
        };
    }
}
