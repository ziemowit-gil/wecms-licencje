<?php

namespace App\Hub;

/** Wspólne elementy maili wysyłanych automatycznie przez usługę (bez udziału człowieka). */
class SystemMail
{
    public const FOOTER = "--\nTo jest wiadomość wysłana automatycznie przez usługę SektorCMS: licencje i płatności.";

    public static function body(string $text): string
    {
        return rtrim($text)."\n\n".self::FOOTER."\n";
    }
}
