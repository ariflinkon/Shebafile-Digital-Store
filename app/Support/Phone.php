<?php

namespace App\Support;

/** Phone numbers in E.164 form; Bangladeshi numbers become +8801XXXXXXXXX. */
class Phone
{
    public static function normalize(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }

        // Bangla digits → ASCII
        $phone = strtr($phone, array_combine(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9)));
        $plus = str_starts_with($phone, '+') || str_starts_with($phone, '00');
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($phone, '00')) {
            $digits = substr($digits, 2);
        }

        if (preg_match('/^(?:880|0)?(1[3-9]\d{8})$/', $digits, $m)) {
            return '+880'.$m[1];
        }

        if (strlen($digits) < 6 || strlen($digits) > 15) {
            return null;
        }

        return ($plus ? '+' : '').$digits;
    }
}
