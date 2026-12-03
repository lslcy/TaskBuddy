<?php

namespace App\Services;

final class RfidUid
{
    public function normalize(string $value): ?string
    {
        $value = strtoupper(trim($value, ' '));

        if (preg_match('/\A(?:[A-F0-9]{2}:)+[A-F0-9]{2}\z/', $value)
            || preg_match('/\A(?:[A-F0-9]{2} +)+[A-F0-9]{2}\z/', $value)) {
            $value = str_replace([':', ' '], '', $value);
        }

        return in_array(strlen($value), [8, 14, 20], true) && ctype_xdigit($value) ? $value : null;
    }
}
