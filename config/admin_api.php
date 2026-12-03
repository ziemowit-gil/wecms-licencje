<?php

return [
    // Prefiks ukrytego API administracyjnego (pod /api/). Najlepiej własny, trudny do zgadnięcia, ustawiony
    // w .env serwera — nie trafia do repozytorium ani do interfejsu.
    'prefix' => trim((string) env('ADMIN_API_PREFIX', 'admin'), '/'),
];
