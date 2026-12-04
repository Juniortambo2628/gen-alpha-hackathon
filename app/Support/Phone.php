<?php

namespace App\Support;

class Phone
{
    /** Normalises a Kenyan mobile number to +254XXXXXXXXX, or returns null if it is not one. */
    public static function normaliseKenyan(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);
        if ($digits === null || $digits === '') {
            return null;
        }
        if (str_starts_with($digits, '254')) {
            $digits = substr($digits, 3);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        // Kenyan mobile numbers: 7XXXXXXXX or 1XXXXXXXX (9 digits after the country code).
        return preg_match('/^[71]\d{8}$/', $digits) ? '+254'.$digits : null;
    }
}
