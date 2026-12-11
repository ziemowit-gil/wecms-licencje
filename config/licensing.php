<?php

return [
    // Klucz prywatny RSA (PEM) do podpisywania licencji. NIGDY w repozytorium ani w public/.
    // Ta sama para co LICENSE_PUBLIC_KEY w instalacjach SektorCMS.
    'private_key_path' => env('LICENSE_PRIVATE_KEY_PATH') ?: storage_path('app/private/license-private.pem'),

    // Edycje zapisywane w kluczu (pole „x”). SektorCMS traktuje każdą poza „free” jako wersję płatną
    // (App\Support\Edition w feer-web).
    'editions' => [
        'free' => 'Darmowa',
        'standard' => 'Płatna — standard',
        'premium' => 'Płatna — premium',
        'municipality' => 'Płatna — samorząd',
    ],

    // Wzorcowa paczka SektorCMS (ZIP z aktualnymi plikami, bez .env) dla „Wydaj paczkę” na karcie witryny.
    // Budowana i wgrywana skryptem scripts/wecms-package.sh z feer-web.
    'package_path' => env('WECMS_PACKAGE_PATH') ?: storage_path('app/private/packages/wecms.zip'),

    // Ile dni przed wygaśnięciem licencja trafia do „wygasające”.
    'expiring_days' => 30,
];
