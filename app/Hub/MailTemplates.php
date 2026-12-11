<?php

namespace App\Hub;

use App\Hub\Tickets\MimeMessage;
use App\Models\MailTemplate;
use App\Models\Order;
use App\Models\Service;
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
        'demo_do' => 'ostatni dzień ważności wersji demo',
        'konta' => 'tabela kont demo w panelu CMS (rola, login, hasło)',
        'platnosc_numer' => 'numer ostatniej płatności do zapłaty',
        'platnosc_kwota' => 'kwota brutto tej płatności',
        'platnosc_link' => 'link do strony płatności',
        'termin' => 'termin tej płatności',
        'usluga' => 'usługi dodatkowe klienta z adresami, np. Nextcloud (https://nc.example.org)',
        'podpis' => 'imię i nazwisko zalogowanego użytkownika panelu',
    ];

    /** @return array<string, string> wartości pól (puste, gdy brak danych) */
    public static function values(Site $site, ?string $signature = null): array
    {
        $site->loadMissing('customer');
        $order = $site->exists ? Order::pending()->where('site_id', $site->id)->latest('id')->first() : null;
        $url = $site->domain ? 'https://'.$site->domain : '';

        return [
            'klient' => (string) $site->customer?->name,
            'osoba' => (string) $site->customer?->contact_person,
            'witryna' => (string) $site->name,
            'domena' => (string) $site->domain,
            'adres' => $url,
            'panel' => $url !== '' ? $url.'/login' : '',
            'login' => (string) $site->demo_login,
            'haslo' => (string) $site->demo_password,
            'demo_do' => (string) $site->demo_until?->format('d.m.Y'),
            'konta' => self::accountsText($site),
            'platnosc_numer' => (string) $order?->number,
            'platnosc_kwota' => $order ? $order->grossLabel() : '',
            'platnosc_link' => $order ? $order->payUrl() : '',
            'termin' => (string) $order?->due_on?->format('d.m.Y'),
            'usluga' => $site->customer ? $site->customer->services()->get()
                ->map(fn (Service $s) => $s->name.($s->url ? " ({$s->url})" : ''))->implode(', ') : '',
            'podpis' => (string) ($signature ?? auth()->user()?->name),
        ];
    }

    /** @return array{subject: string, body: string, html: string, missing: list<string>} missing = pola użyte w szablonie, ale bez danych */
    public static function render(MailTemplate $template, Site $site, ?string $signature = null): array
    {
        $values = self::values($site, $signature);
        $used = [];
        $replace = function (string $text, bool $html = false) use ($values, $site, &$used): string {
            return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($values, $site, $html, &$used) {
                if (! array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                $used[$m[1]] = true;
                if ($values[$m[1]] === '') {
                    return $m[0];
                }
                if (! $html) {
                    return $values[$m[1]];
                }

                return $m[1] === 'konta' ? "\x00".self::accountsHtml($site)."\x00" : e($values[$m[1]]);
            }, $html ? e($text) : $text);
        };

        $subject = $replace($template->subject);
        if ($template->getAttribute('format') === 'html') {
            // Dowolna treść z edytora: HTML już oczyszczony, pola wstawiane ze znakami ucieczki.
            $body = $replace(MimeMessage::htmlToText((string) $template->body));
            $filled = preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($values, $site, &$used) {
                if (! array_key_exists($m[1], $values)) {
                    return $m[0];
                }
                $used[$m[1]] = true;
                if ($values[$m[1]] === '') {
                    return $m[0];
                }

                return $m[1] === 'konta' ? self::accountsHtml($site) : e($values[$m[1]]);
            }, (string) $template->body);
            $html = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#1d1d1a;">'.$filled.'</div>';
        } else {
            $body = $replace($template->body);
            $html = self::paragraphs($replace($template->body, true));
        }
        $missing = array_values(array_filter(array_keys($used), fn ($k) => $values[$k] === ''));

        return compact('subject', 'body', 'html', 'missing');
    }

    /** Konta demo jako tabela tekstowa (stałe kolumny; czytelna w każdym programie pocztowym czcionką o stałej szerokości). */
    public static function accountsText(Site $site): string
    {
        $accounts = $site->demo_accounts ?? [];
        if (! $accounts) {
            return '';
        }
        $rows = array_merge([['Rola', 'Login (e-mail)', 'Hasło']], array_map(fn ($a) => [$a['label'], $a['email'], $a['password']], $accounts));
        $width = [];
        foreach ($rows as $row) {
            foreach ($row as $i => $cell) {
                $width[$i] = max($width[$i] ?? 0, mb_strlen($cell));
            }
        }
        $line = fn (array $row) => rtrim(implode('  ', array_map(fn ($cell, $i) => $cell.str_repeat(' ', $width[$i] - mb_strlen($cell)), $row, array_keys($row))));
        $out = [$line($rows[0]), $line(array_map(fn ($w) => str_repeat('-', $w), $width))];
        foreach (array_slice($rows, 1) as $row) {
            $out[] = $line($row);
        }

        return implode("\n", $out);
    }

    /** Konta demo jako tabela HTML (do wklejenia w program pocztowy z formatowaniem). */
    public static function accountsHtml(Site $site): string
    {
        $cell = 'border:1px solid #6b6b66;padding:6px 10px;text-align:left;vertical-align:top;';
        $out = '<table style="border-collapse:collapse;font-family:Arial,sans-serif;font-size:14px;margin:8px 0;">'
            .'<thead><tr style="background:#1d1d1a;color:#ffffff;"><th style="'.$cell.'">Rola</th><th style="'.$cell.'">Login (e-mail)</th><th style="'.$cell.'">Hasło</th></tr></thead><tbody>';
        foreach ($site->demo_accounts ?? [] as $a) {
            $out .= '<tr><td style="'.$cell.'">'.e($a['label']).'</td><td style="'.$cell.'font-family:Consolas,monospace;">'.e($a['email'])
                .'</td><td style="'.$cell.'font-family:Consolas,monospace;">'.e($a['password']).'</td></tr>';
        }

        return $out.'</tbody></table>';
    }

    /** Tekst (już z HTML-em pól) na akapity; tabela kont zostaje osobnym blokiem. */
    private static function paragraphs(string $escaped): string
    {
        $html = '';
        foreach (preg_split('/\x00/', $escaped) as $i => $part) {
            if ($i % 2 === 1) {
                $html .= $part;

                continue;
            }
            foreach (preg_split("/\n{2,}/", trim($part, "\n")) as $p) {
                if (trim($p) !== '') {
                    $html .= '<p style="margin:0 0 12px;">'.nl2br($p, false).'</p>';
                }
            }
        }

        return '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.5;color:#1d1d1a;">'.$html.'</div>';
    }
}
