<?php

namespace App\Hub;

use App\Models\Service;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Stan usługi dodatkowej z zewnątrz: kod HTTP, czas odpowiedzi, certyfikat SSL, a dla Nextclouda
 * publiczne status.php (wersja, tryb konserwacji, potrzebna aktualizacja bazy). `hub:check-sites` co godzinę.
 */
final class ServiceHealth
{
    public static function check(Service $service): array
    {
        $url = rtrim((string) $service->url, '/');
        $result = ['url' => $url, 'http' => null, 'ms' => null, 'ssl_expires_at' => null, 'error' => null, 'nextcloud' => null];
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            $result['error'] = 'brak adresu usługi';
            $service->forceFill(['health' => $result, 'health_checked_at' => now()])->save();

            return $result;
        }

        $http = fn () => Http::timeout((int) config('hub.health_timeout', 10))->withHeaders(['User-Agent' => 'SektorCMS-hub-monitor']);
        $start = microtime(true);
        try {
            $response = $http()->withoutRedirecting()->get($url.'/');
            $result['http'] = $response->status();
            $result['ms'] = (int) round((microtime(true) - $start) * 1000);
        } catch (Throwable $e) {
            $result['error'] = mb_substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200);
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        if (str_starts_with($url, 'https://') && $host !== '') {
            $result['ssl_expires_at'] = SiteHealth::sslExpiry($host);
        }

        if ($service->kind === 'nextcloud' && $result['error'] === null) {
            try {
                $status = $http()->acceptJson()->get($url.'/status.php');
                $json = $status->json();
                $result['nextcloud'] = is_array($json) && isset($json['installed']) ? [
                    'version' => (string) ($json['versionstring'] ?? $json['version'] ?? ''),
                    'installed' => (bool) $json['installed'],
                    'maintenance' => (bool) ($json['maintenance'] ?? false),
                    'needs_db_upgrade' => (bool) ($json['needsDbUpgrade'] ?? false),
                ] : ['error' => 'status.php nie zwrócił danych Nextclouda (kod '.$status->status().')'];
            } catch (Throwable $e) {
                $result['nextcloud'] = ['error' => mb_substr($e->getMessage(), 0, 200)];
            }
        }

        $service->forceFill(['health' => $result, 'health_checked_at' => now()])->save();

        return $result;
    }

    /** @return list<array{level: string, text: string}> */
    public static function issues(Service $service): array
    {
        $out = [];
        $health = $service->health;
        if (! $health) {
            return $out;
        }
        $code = $health['http'] ?? null;
        if (! empty($health['error'])) {
            $out[] = ['level' => 'error', 'text' => 'Usługa nie odpowiada: '.$health['error']];
        } elseif ($code !== null && $code >= 500) {
            $out[] = ['level' => 'error', 'text' => "Usługa odpowiada błędem {$code}."];
        } elseif ($code !== null && $code >= 400 && $code !== 401) {
            $out[] = ['level' => 'warn', 'text' => "Usługa odpowiada kodem {$code}."];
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
        $nc = $health['nextcloud'] ?? null;
        if (is_array($nc)) {
            if (! empty($nc['error'])) {
                $out[] = ['level' => 'warn', 'text' => 'Nextcloud: '.$nc['error'].'.'];
            } else {
                if (! empty($nc['maintenance'])) {
                    $out[] = ['level' => 'error', 'text' => 'Nextcloud jest w trybie konserwacji.'];
                }
                if (! empty($nc['needs_db_upgrade'])) {
                    $out[] = ['level' => 'error', 'text' => 'Nextcloud czeka na aktualizację bazy (occ upgrade).'];
                }
                if (isset($nc['installed']) && ! $nc['installed']) {
                    $out[] = ['level' => 'error', 'text' => 'Nextcloud nie jest zainstalowany.'];
                }
            }
        }

        return $out;
    }
}
