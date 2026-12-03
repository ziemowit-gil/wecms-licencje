<?php

namespace App\Hub;

use App\Models\Site;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Jednorazowe logowanie z usługi do panelu CMS jako administrator.
 *
 * Link ważny 60 s: base64url(json) . "." . base64url(hmac_sha256). Kluczem HMAC jest skrót
 * sha256 tokenu witryny — usługa trzyma tylko ten skrót, a CMS liczy go z tokenu, który ma w .env.
 * CMS (moduł wecms_hub) sprawdza podpis, adresata, termin i jednorazowość (nonce).
 */
final class AdminLogin
{
    public const TTL = 60;

    public static function url(Site $site, string $email, string $by): string
    {
        if (! $site->api_token_hash) {
            throw new RuntimeException('Witryna nie ma tokenu API — wygeneruj go i połącz CMS.');
        }

        $base = self::baseUrl($site);
        $payload = [
            'aud' => strtolower((string) parse_url($base, PHP_URL_HOST)),
            'exp' => now()->addSeconds(self::TTL)->getTimestamp(),
            'nonce' => Str::random(32),
            'email' => $email,
            'by' => $by,
        ];

        return $base.'/wecms-hub/sso?t='.self::sign($payload, $site->api_token_hash);
    }

    /** Jednorazowy sygnał „zsynchronizuj się teraz” dla CMS (np. po zmianie danych wersji demo). */
    public static function syncUrl(Site $site): string
    {
        if (! $site->api_token_hash) {
            throw new RuntimeException('Witryna nie ma tokenu API.');
        }
        $base = self::baseUrl($site);
        $payload = [
            'aud' => strtolower((string) parse_url($base, PHP_URL_HOST)),
            'exp' => now()->addSeconds(self::TTL)->getTimestamp(),
            'nonce' => Str::random(32),
            'act' => 'sync',
        ];

        return $base.'/wecms-hub/sync-now?t='.self::sign($payload, $site->api_token_hash);
    }

    public static function sign(array $payload, string $secret): string
    {
        $body = self::b64(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $body.'.'.self::b64(hash_hmac('sha256', $body, $secret, true));
    }

    /** Adres instalacji: z ostatniego raportu CMS (app_url), inaczej https://domena. */
    public static function baseUrl(Site $site): string
    {
        $reported = (string) ($site->last_report['app_url'] ?? '');
        if (preg_match('#^https?://[^/\s]+#i', $reported, $m)) {
            return rtrim($m[0], '/');
        }

        return 'https://'.preg_replace('#^https?://#i', '', rtrim($site->domain, '/'));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
