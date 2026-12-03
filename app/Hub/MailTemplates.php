<?php

namespace App\Hub;

use App\Models\MailTemplate;
use App\Models\Order;
use App\Models\Site;

/** Uzupełnia szablon maila danymi witryny, klienta, wersji demo i ostatniej płatności do zapłaty. */
class MailTemplates
{
    /** Pola dostępne w szablonach: nazwa => opis. */
    public const FIELDS = [
        'klient' => 'nazwa klienta',
        'osoba' => 'osoba kontaktowa klienta',
        'witryna' => 'nazwa witryny w panelu',
        'domena' => 'domena, np. pietrus.org.pl',
        'adres' => 'adres strony z https://',
        'panel' => 'adres logowania do panelu CMS',
        'login' => 'login wersji demo',
        'haslo' => 'hasło wersji demo',
        'platnosc_numer' => 'numer ostatniej płatności do zapłaty',
        'platnosc_kwota' => 'kwota brutto tej płatności',
        'platnosc_link' => 'link do strony płatności',
        'termin' => 'termin tej płatności',
        'podpis' => 'imię i nazwisko zalogowanego użytkownika panelu',
    ];

    /** @return array<string, string> wartości pól (puste, gdy brak danych) */
    public static function values(Site $site, ?string $signature = null): array
    {
        $site->loadMissing('customer');
        $order = Order::pending()->where('site_id', $site->id)->latest('id')->first();
        $url = 'https://'.$site->domain;

        return [
            'klient' => (string) $site->customer?->name,
            'osoba' => (string) $site->customer?->contact_person,
            'witryna' => (string) $site->name,
            'domena' => (string) $site->domain,
            'adres' => $url,
            'panel' => $url.'/login',
            'login' => (string) $site->demo_login,
            'haslo' => (string) $site->demo_password,
            'platnosc_numer' => (string) $order?->number,
            'platnosc_kwota' => $order ? $order->grossLabel() : '',
            'platnosc_link' => $order ? $order->payUrl() : '',
            'termin' => (string) $order?->due_on?->format('d.m.Y'),
            'podpis' => (string) ($signature ?? auth()->user()?->name),
        ];
    }

    /** @return array{subject: string, body: string, missing: list<string>} missing = pola użyte w szablonie, ale bez danych */
    public static function render(MailTemplate $template, Site $site, ?string $signature = null): array
    {
        $values = self::values($site, $signature);
        $used = [];
        $replace = function (string $text) use ($values, &$used): string {
            return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($values, &$used) {
                if (! array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                $used[$m[1]] = true;

                return $values[$m[1]] !== '' ? $values[$m[1]] : $m[0];
            }, $text);
        };

        $subject = $replace($template->subject);
        $body = $replace($template->body);
        $missing = array_values(array_filter(array_keys($used), fn ($k) => $values[$k] === ''));

        return compact('subject', 'body', 'missing');
    }
}
