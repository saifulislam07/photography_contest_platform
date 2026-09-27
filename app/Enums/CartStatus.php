<?php

namespace App\Enums;

enum CartStatus: string
{
    case Open = 'open';
    case CheckedOut = 'checked_out';
    case Abandoned = 'abandoned';
}
