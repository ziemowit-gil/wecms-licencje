<?php

/**
 * Helpdesk SektorCMS: zgłoszenia ze skrzynki pomocy (IMAP), odpowiedzi przez kolejkę w bazie.
 * Pobieranie i wysyłka chodzą tylko z crona (`hub:helpdesk-fetch`, `hub:helpdesk-send`):
 * PHP strony na s89 nie ma proc_open. Dane dostępu wyłącznie w .env na serwerze.
 */
return [
    // Adres skrzynki: Reply-To odpowiedzi, a przy SMTP skrzynki także nadawca.
    'address' => env('HELPDESK_ADDRESS', ''),
    'from_name' => env('HELPDESK_FROM_NAME', 'Wsparcie CMS – Fundacja FEER'),

    // Osobne włączniki: pobieranie poczty i wysyłka do klientów. Wyłączona wysyłka = wiadomości czekają w kolejce.
    'fetch_enabled' => (bool) env('HELPDESK_FETCH_ENABLED', false),
    'send_enabled' => (bool) env('HELPDESK_SEND_ENABLED', false),

    'imap' => [
        'host' => env('HELPDESK_IMAP_HOST', ''),
        'port' => (int) env('HELPDESK_IMAP_PORT', 993),
        'encryption' => env('HELPDESK_IMAP_ENCRYPTION', 'ssl'), // ssl | tls | none
        'validate_cert' => (bool) env('HELPDESK_IMAP_VALIDATE_CERT', true),
        'username' => env('HELPDESK_IMAP_USERNAME', ''),
        'password' => env('HELPDESK_IMAP_PASSWORD', ''),
        'folder' => env('HELPDESK_IMAP_FOLDER', 'INBOX'),
        'batch' => (int) env('HELPDESK_IMAP_BATCH', 30),
    ],

    // SMTP skrzynki (puste = domyślny mailer aplikacji, nadawca MAIL_FROM_ADDRESS, np. feer@feer.usermd.net).
    'smtp' => [
        'host' => env('HELPDESK_SMTP_HOST', ''),
        'port' => (int) env('HELPDESK_SMTP_PORT', 587),
        'username' => env('HELPDESK_SMTP_USERNAME', ''),
        'password' => env('HELPDESK_SMTP_PASSWORD', ''),
    ],

    // Potwierdzenie z numerem zgłoszenia przy nowym zgłoszeniu (nie do automatów i adresów no-reply).
    'auto_reply' => (bool) env('HELPDESK_AUTO_REPLY', true),

    'signature' => env('HELPDESK_SIGNATURE', "Pozdrawiamy\nZespół wsparcia SektorCMS, Fundacja FEER"),

    // Załączniki przychodzące: limit jednego pliku (MB). Większe pomijamy z adnotacją w wątku.
    'attachment_max_mb' => (int) env('HELPDESK_ATTACHMENT_MAX_MB', 15),

    // Ile prób wysyłki, zanim wiadomość dostanie stan „błąd” (ponów ręcznie w wątku).
    'send_attempts' => 5,

    // Domeny poczty ogólnodostępnej: po nich nie przypisujemy klienta (tylko po pełnym adresie).
    'free_domains' => ['gmail.com', 'googlemail.com', 'wp.pl', 'o2.pl', 'onet.pl', 'op.pl', 'onet.eu', 'interia.pl', 'interia.eu',
        'poczta.fm', 'tlen.pl', 'gazeta.pl', 'vp.pl', 'outlook.com', 'hotmail.com', 'live.com', 'icloud.com', 'me.com',
        'yahoo.com', 'proton.me', 'protonmail.com', 'yandex.com', 'aol.com', 'go2.pl', 'int.pl', 'buziaczek.pl', 'autograf.pl'],
];
