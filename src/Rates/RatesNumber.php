<?php

namespace App\Rates;

final class RatesNumber
{
    /** Percent from "33,5", "33.5" or a fraction such as 0.335 coming from Excel. */
    public static function percent(mixed $value, bool $fraction = false): ?float
    {
        $text = str_replace([' ', ',', '%'], ['', '.', ''], trim((string) $value));
        if ($text === '' || !is_numeric($text)) {
            return null;
        }

        $number = (float) $text;
        if ($fraction) {
            $number *= 100;
        }
        $number = round($number, 2);

        return $number >= 0 && $number <= 100 ? $number : null;
    }
}
