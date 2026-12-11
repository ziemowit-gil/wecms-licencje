<?php

namespace App\Hub;

use App\Models\Site;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Stan instalacji SektorCMS: co wiemy z raportu CMS (wersja, PHP, ostatni kontakt) i ze sprawdzenia
 * strony z zewnątrz (kod HTTP, czas odpowiedzi, ważność certyfikatu SSL). `hub:check-sites` co godzinę.
 */
final class SiteHealth
{
    private static ?string $latest = null;

    /** Sprawdza stronę z zewnątrz i zapisuje wynik w sites.health. */
    public static function check(Site $site): array
    {
        $base = AdminLogin::baseUrl($site);
        $host = (string) parse_url($base, PHP_URL_HOST);
        $result = ['url' => $base, 'http' => null, 'ms' => null, 'ssl_expires_at' => null, 'error' => null];

        $start = microtime(true);
        try {
            $response = Http::timeout((int) config('hub.health_timeout', 10))->withoutRedirecting()
                ->withHeaders(['User-Agent' => 'SektorCMS-hub-monitor'])->get($base.'/');
            $result['http'] = $response->status();
            $result['ms'] = (int) round((microtime(true) - $start) * 1000);
        } catch (Throwable $e) {
            $result['error'] = mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200);
        }

        if (str_starts_with($base, 'https://') && $host !== '') {
            $result['ssl_expires_at'] = self::sslExpiry($host);
        }

        $site->forceFill(['health' => $result, 'health_checked_at' => now()])->save();

        return $result;
    }

    public static function sslExpiry(string $host): ?string
    {
        try {
            $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
            $client = @stream_socket_client("ssl://{$host}:443", $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $ctx);
            if (! $client) {
                return null;
            }
            $cert = stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? null;
            fclose($client);
            $info = $cert ? openssl_x509_parse($cert) : null;

            return isset($info['validTo_time_t']) ? date(DATE_ATOM, (int) $info['validTo_time_t']) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Najnowsza wersja SektorCMS: z konfiguracji albo najwyższa zgłoszona przez instalacje. */
    public static function latestVersion(): ?string
    {
        if ($configured = config('hub.latest_cms_version')) {
            return (string) $configured;
        }

        return self::$latest ??= Site::whereNotNull('last_report')->get()
            ->map(fn (Site $s) => (string) ($s->last_report['cms_version'] ?? ''))
            ->filter()->sort(fn ($a, $b) => version_compare($a, $b))->last() ?? '';
    }

    public static function forgetLatest(): void
    {
        self::$latest = null;
    }

    /** @return list<array{level: string, text: string}> level: error|warn|info */
    public static function issues(Site $site): array
    {
        $out = [];
        $report = $site->last_report ?? [];

        if (! $site->api_token_hash) {
            $out[] = ['level' => 'info', 'text' => 'CMS niepołączony z usługą (brak tokenu).'];
        } elseif (! $site->last_seen_at) {
            $out[] = ['level' => 'warn', 'text' => 'CMS jeszcze się nie zgłosił.'];
        } elseif ($site->last_seen_at->lt(now()->subDays(2))) {
            $out[] = ['level' => 'warn', 'text' => 'CMS nie zgłasza się od '.$site->last_seen_at->format('d.m.Y').' (sprawdź cron schedule:run).'];
        }

        $version = (string) ($report['cms_version'] ?? '');
        $latest = self::latestVersion();
        if ($version !== '' && $latest && version_compare($version, $latest, '<')) {
            $out[] = ['level' => 'warn', 'text' => "Starsza wersja SektorCMS {$version} (najnowsza {$latest})."];
        }

        $php = (string) ($report['php'] ?? '');
        if ($php !== '' && version_compare($php, (string) config('hub.min_php', '8.3'), '<')) {
            $out[] = ['level' => 'warn', 'text' => "Stare PHP {$php} (zalecane ".config('hub.min_php', '8.3').' lub nowsze).'];
        }

        $health = $site->health ?? null;
        if ($health) {
            $code = $health['http'] ?? null;
            if (! empty($health['error'])) {
                $out[] = ['level' => 'error', 'text' => 'Strona nie odpowiada: '.$health['error']];
            } elseif ($code !== null && $code >= 500) {
                $out[] = ['level' => 'error', 'text' => "Strona odpowiada błędem {$code}."];
            } elseif ($code !== null && $code >= 400 && $code !== 401) {
                $out[] = ['level' => 'warn', 'text' => "Strona odpowiada kodem {$code}."];
            }

            if (! empty($health['ssl_expires_at'])) {
                $days = (int) floor((strtotime($health['ssl_expires_at']) - time()) / 86400);
                $date = date('d.m.Y', strtotime($health['ssl_expires_at']));
                if ($days < 0) {
                    $out[] = ['level' => 'error', 'text' => "Certyfikat SSL wygasł {$date}."];
                } elseif ($days < (int) config('hub.ssl_warn_days', 14)) {
                    $out[] = ['level' => 'warn', 'text' => "Certyfikat SSL wygasa {$date} (za {$days} dni)."];
                }
            }
        }

        return $out;
    }

    /** Opis kodu HTTP dla człowieka. */
    public static function httpLabel(?int $code): string
    {
        return match (true) {
            $code === null => 'brak odpowiedzi',
            $code === 401 => '401 (chroniona hasłem — w porządku)',
            $code >= 200 && $code < 300 => "{$code} (działa)",
            $code >= 300 && $code < 400 => "{$code} (przekierowanie)",
            default => (string) $code,
        };
    }
}
