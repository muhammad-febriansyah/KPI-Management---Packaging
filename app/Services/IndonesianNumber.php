<?php

namespace App\Services;

class IndonesianNumber
{
    /**
     * Reads a number typed the Indonesian way in an Excel text cell: a dot separates thousands and
     * a comma starts the decimals, with an optional Rp in front. Real number cells are already
     * numbers and stay untouched. Text that does not fit (including a dot that is not followed by
     * exactly three digits) is returned as typed, marked so validation rejects it instead of
     * guessing what was meant.
     */
    public static function parse(mixed $value, int $maxDecimals = 3): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $typed = trim((string) preg_replace('/^\s*rp\.?\s*/iu', '', $value));

        if (in_array($typed, ['', '-', '—'], true)) {
            return null;
        }

        if (preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,'.$maxDecimals.'}))?$/', $typed, $matches) !== 1) {
            return is_numeric($typed) ? '"'.$typed.'"' : $typed;
        }

        $whole = str_replace('.', '', $matches[1]);
        $fraction = rtrim($matches[2] ?? '', '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }
}
