<?php

/** Usługa SaaS dla instalacji SektorCMS: witryny, usługi, płatności. */
return [
    // Publiczna strona /darmowy-token: każdy może zarejestrować instalację wersji bezpłatnej i dostać token.
    'public_tokens' => (bool) env('HUB_PUBLIC_TOKENS', true),

    // Stan instalacji. Najnowsza wersja SektorCMS: pusta = najwyższa zgłoszona przez instalacje.
    'latest_cms_version' => env('HUB_LATEST_CMS_VERSION', ''),
    'min_php' => env('HUB_MIN_PHP', '8.3'),
    'ssl_warn_days' => (int) env('HUB_SSL_WARN_DAYS', 14),
    'health_timeout' => (int) env('HUB_HEALTH_TIMEOUT', 10),

    // Helpdesk FreeScout z modułem FeerCrm (token = FEERCRM_HUB_TOKEN w .env FreeScout).
    'helpdesk' => [
        'url' => env('HUB_HELPDESK_URL', ''),
        'token' => env('HUB_HELPDESK_TOKEN', ''),
    ],

    // Sprzedawca na fakturach i proformach.
    'seller' => [
        'name' => env('HUB_SELLER_NAME', ''),
        'address' => env('HUB_SELLER_ADDRESS', ''),   // „ul. Przykładowa 1, 00-001 Miasto”
        'nip' => env('HUB_SELLER_NIP', ''),
        'place' => env('HUB_SELLER_PLACE', ''),       // miejsce wystawienia
        'vat_note' => env('HUB_SELLER_VAT_NOTE', ''), // np. podstawa zwolnienia z VAT
    ],

    // Faktura wystawia się sama po opłaceniu zamówienia (lokalnie albo w Fakturowni).
    // Numer faktury lokalnej: {prefiks}/{n}/{rok}, np. FSP/CMS/1/2026.
    'invoice_prefix' => env('HUB_INVOICE_PREFIX', 'FSP/CMS'),
    'invoices_auto' => (bool) env('HUB_INVOICES_AUTO', true),

    // KSeF (Krajowy System e-Faktur, API 2.0): faktury lokalne trafiają do KSeF same.
    // Token KSeF wygeneruj w Aplikacji Podatnika KSeF (uprawnienie „wystawianie faktur”, InvoiceWrite)
    // dla NIP sprzedawcy (HUB_SELLER_NIP). Środowisko: test | demo | prod.
    // Przy połączonej Fakturowni KSeF obsługuje Fakturownia, a ta wysyłka jest wyłączona.
    'ksef' => [
        'enabled' => (bool) env('KSEF_ENABLED', false),
        'env' => env('KSEF_ENV', 'test'),
        'token' => env('KSEF_TOKEN', ''),
        'timeout' => (int) env('KSEF_TIMEOUT', 30),
    ],

    // Fakturownia (opcjonalnie; tam też wysyłka do KSeF): subdomena konta i token API.
    'fakturownia' => [
        'domain' => env('FAKTUROWNIA_DOMAIN', ''),
        'token' => env('FAKTUROWNIA_API_TOKEN', ''),
    ],

    // Ile dni przed końcem usługi powstaje zamówienie odnowienia (`hub:renewals`) i usługa jest „wygasa wkrótce”.
    'renewal_days' => (int) env('HUB_RENEWAL_DAYS', 30),

    // Termin płatności zamówienia (dni).
    'payment_days' => (int) env('HUB_PAYMENT_DAYS', 14),

    // Dane do przelewu na stronie płatności. Puste konto = „dane do przelewu prześlemy e-mailem”.
    'bank' => [
        'recipient' => env('HUB_BANK_RECIPIENT', ''),
        'address' => env('HUB_BANK_ADDRESS', ''),
        'account' => env('HUB_BANK_ACCOUNT', ''),
    ],

    // Kontakt w sprawie płatności i licencji (pokazywany w CMS i na stronie płatności).
    'contact_email' => env('HUB_CONTACT_EMAIL', ''),

    // Maile o przedłużeniu i wygaśnięciu wersji demo dla administratora (po przecinku); puste = contact_email, potem użytkownicy panelu.
    'demo_notify_email' => env('HUB_DEMO_NOTIFY_EMAIL', ''),

    // Masowa korespondencja z listy klientów: ile maili w jednej partii (pierwsza od razu, kolejne co minutę z harmonogramu).
    'campaign_batch' => (int) env('HUB_CAMPAIGN_BATCH', 20),

    // Powiadomienia e-mail do klientów (nowe zamówienie odnowienia, opłacenie). Wymaga skonfigurowanej poczty.
    'notify_customers' => (bool) env('HUB_NOTIFY_CUSTOMERS', false),

    // Przelewy24 — opcjonalnie. Bez merchant_id strona płatności pokazuje tylko przelew.
    'p24' => [
        'merchant_id' => env('P24_MERCHANT_ID'),
        'pos_id' => env('P24_POS_ID'),
        'crc' => env('P24_CRC'),
        'api_key' => env('P24_API_KEY'),
        'sandbox' => (bool) env('P24_SANDBOX', true),
    ],

    // Logowanie do panelu przez Logto (logowanie jednokrotne FEER, OIDC + PKCE).
    // Wchodzi tylko istniejący użytkownik panelu z tym samym, potwierdzonym e-mailem.
    'logto' => [
        'issuer' => rtrim((string) env('LOGTO_ISSUER', ''), '/'),   // np. https://logto.feer.org.pl/oidc
        'client_id' => env('LOGTO_CLIENT_ID', ''),
        'client_secret' => env('LOGTO_CLIENT_SECRET', ''),
        'timeout' => 15,
    ],
    // false = tylko Logto (formularz hasła znika). Gdy Logto nie jest skonfigurowane, hasło działa zawsze.
    'password_login' => (bool) env('HUB_PASSWORD_LOGIN', true),
];
