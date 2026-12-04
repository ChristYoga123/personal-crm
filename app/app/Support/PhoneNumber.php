<?php

namespace App\Support;

/**
 * Normalises phone numbers to +62… form. Numbers pasted from WhatsApp or Contacts often carry invisible direction
 * marks, non-breaking spaces or special hyphens, so only digits (and a leading +) are kept.
 */
class PhoneNumber
{
    public const Pattern = '/^\+[1-9][0-9]{7,14}$/';

    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $hasPlus = str_starts_with(preg_replace('/[^\d+]/u', '', $value) ?? '', '+');
        $digits = preg_replace('/\D/u', '', $value) ?? '';

        if ($digits === '') {
            return $value;
        }

        return match (true) {
            $hasPlus => '+'.$digits,
            str_starts_with($digits, '0') => '+62'.substr($digits, 1),
            str_starts_with($digits, '62') => '+'.$digits,
            str_starts_with($digits, '8') => '+62'.$digits,
            default => '+'.$digits,
        };
    }

    /**
     * wa.me link for a normalised number.
     */
    public static function whatsappLink(?string $value): ?string
    {
        $number = self::normalize($value);

        return $number !== null && preg_match(self::Pattern, $number) ? 'https://wa.me/'.ltrim($number, '+') : null;
    }
}
