<?php

namespace App\Services\Entries;

use App\Models\Edition;
use App\Models\Entry;
use RuntimeException;

/**
 * Anonymous public entry codes such as "E27-7K3QX9": the edition year and six
 * random characters. Nothing about the photographer goes into a code. The
 * alphabet leaves out 0/O and 1/I so codes can be read out over the phone.
 */
class EntryCodeGenerator
{
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const LENGTH = 6;

    public function generate(Edition $edition): string
    {
        $prefix = 'E'.substr((string) $edition->year, -2).'-';

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = $prefix.$this->randomPart();

            // Include soft-deleted entries: a code is never reused.
            if (! Entry::withTrashed()->where('code', $code)->exists()) {
                return $code;
            }
        }

        // 32^6 ≈ 1 billion codes per edition; ten collisions in a row means something is wrong.
        throw new RuntimeException('Could not generate a unique entry code.');
    }

    private function randomPart(): string
    {
        $part = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < self::LENGTH; $i++) {
            $part .= self::ALPHABET[random_int(0, $max)];
        }

        return $part;
    }
}
