<?php

namespace App\Hub;

use App\Models\Customer;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Helpdesk FreeScout z modułem FeerCrm (helpdesk.feer.org.pl): numer klienta (K-01) i otwarte zgłoszenia.
 * Czyta `GET /klienci-api/hub/klienci` (token HUB_HELPDESK_TOKEN = FEERCRM_HUB_TOKEN po stronie FreeScout).
 * Dopasowanie klienta: zapisany numer → NIP → e-mail → domena witryny.
 */
final class Helpdesk
{
    public static function configured(): bool
    {
        return (string) config('hub.helpdesk.url') !== '' && (string) config('hub.helpdesk.token') !== '';
    }

    /** @return list<array> */
    public static function fetch(): array
    {
        if (! self::configured()) {
            throw new RuntimeException('Helpdesk nie jest skonfigurowany (HUB_HELPDESK_URL, HUB_HELPDESK_TOKEN).');
        }
        $response = Http::timeout(15)->acceptJson()->withToken((string) config('hub.helpdesk.token'))
            ->get(rtrim((string) config('hub.helpdesk.url'), '/').'/klienci-api/hub/klienci');
        if (! $response->successful() || ! is_array($response->json('organizations'))) {
            throw new RuntimeException('Helpdesk odpowiedział kodem '.$response->status().'.');
        }

        return $response->json('organizations');
    }

    /** @return array{matched: int, customers: int, organizations: int} */
    public static function sync(?array $organizations = null): array
    {
        $organizations ??= self::fetch();
        $matched = 0;
        $customers = Customer::with('sites')->get();

        foreach ($customers as $customer) {
            $org = self::match($customer, $organizations);
            $customer->forceFill([
                'helpdesk_code' => $customer->helpdesk_code ?: ($org['code'] ?? null),
                'helpdesk' => $org ? [
                    'code' => $org['code'], 'name' => $org['name'], 'url' => $org['url'],
                    'open_count' => (int) ($org['open_count'] ?? 0), 'tickets' => array_slice($org['tickets'] ?? [], 0, 10),
                ] : null,
                'helpdesk_synced_at' => now(),
            ])->save();
            $matched += $org ? 1 : 0;
        }

        return ['matched' => $matched, 'customers' => $customers->count(), 'organizations' => count($organizations)];
    }

    public static function match(Customer $customer, array $organizations): ?array
    {
        $norm = fn (?string $v) => strtolower(trim((string) $v));
        $digits = fn (?string $v) => preg_replace('/\D+/', '', (string) $v);
        $host = fn (?string $v) => preg_replace('/^www\./', '', strtolower((string) (parse_url(str_contains((string) $v, '://') ? $v : 'https://'.$v, PHP_URL_HOST) ?? '')));

        if ($customer->helpdesk_code) {
            foreach ($organizations as $org) {
                if ($norm($org['code'] ?? '') === $norm($customer->helpdesk_code)) {
                    return $org;
                }
            }
        }

        $nip = $digits($customer->nip);
        if (strlen($nip) === 10) {
            foreach ($organizations as $org) {
                if ($digits($org['nip'] ?? '') === $nip) {
                    return $org;
                }
            }
        }

        $email = $norm($customer->email);
        if ($email !== '') {
            foreach ($organizations as $org) {
                $emails = array_map($norm, array_merge([$org['email'] ?? ''], $org['emails'] ?? []));
                if (in_array($email, $emails, true)) {
                    return $org;
                }
            }
        }

        $domains = $customer->sites->pluck('domain')->map(fn ($d) => preg_replace('/^www\./', '', strtolower($d)))->all();
        if ($domains) {
            foreach ($organizations as $org) {
                if (($w = $host($org['website'] ?? '')) !== '' && in_array($w, $domains, true)) {
                    return $org;
                }
            }
        }

        return null;
    }
}
