<?php

namespace App\Actions\Pricing;

use App\Models\Coupon;
use App\Models\Edition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bulk-generates unique single-use codes that share one batch id (for the CSV
 * export), e.g. for partners or press. Codes avoid look-alike characters.
 */
class GenerateCoupons
{
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    /**
     * @param  array<string, mixed>  $template  coupon attributes shared by every code
     */
    public function handle(Edition $edition, array $template, int $count, string $prefix = ''): string
    {
        $batch = now()->format('Ymd-His').'-'.Str::lower(Str::random(4));
        $prefix = strtoupper($prefix);

        DB::transaction(function () use ($edition, $template, $count, $prefix, $batch) {
            /** @var array<string, bool> $existing */
            $existing = array_fill_keys(Coupon::query()->where('code', 'like', $prefix.'%')->pluck('code')->all(), true);
            $made = 0;

            while ($made < $count) {
                $code = ($prefix !== '' ? $prefix.'-' : '').$this->random(8);

                if (isset($existing[$code])) {
                    continue;
                }
                $existing[$code] = true;

                $coupon = new Coupon([...$template, 'code' => $code, 'max_uses' => 1, 'max_uses_per_user' => 1, 'batch' => $batch]);
                $coupon->edition_id = $edition->id;
                $coupon->save();
                $made++;
            }
        });

        activity('coupons')->performedOn($edition)->event('coupons_generated')
            ->withProperties(['batch' => $batch, 'count' => $count])->log("Generated {$count} coupon codes");

        return $batch;
    }

    private function random(int $length): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
