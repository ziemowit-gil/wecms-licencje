<?php

namespace App\Hub;

final class Money
{
    /** 123456 → „1 234,56 zł”. */
    public static function format(?int $grosze): string
    {
        return $grosze === null ? '—' : number_format($grosze / 100, 2, ',', "\u{00A0}")."\u{00A0}zł";
    }

    /** „1 234,56” / „1234.5” → 123456. */
    public static function parse(?string $value): ?int
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $value = str_replace([' ', "\u{00A0}", 'zł'], '', $value);
        $value = str_replace(',', '.', $value);

        return (int) round(((float) $value) * 100);
    }
}
