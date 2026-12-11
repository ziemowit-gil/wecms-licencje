<?php

use Illuminate\Support\Facades\Schedule;

// Zamówienia odnowienia usług kończących się w ciągu hub.renewal_days dni.
Schedule::command('hub:renewals')->dailyAt('06:15');

// Stan instalacji: HTTP, czas odpowiedzi, certyfikat SSL.
Schedule::command('hub:check-sites')->hourlyAt(20);

// Helpdesk FreeScout: numery klientów i otwarte zgłoszenia.
Schedule::command('hub:helpdesk-sync')->everyFifteenMinutes();

// KSeF: wysyłka faktur czekających (błąd połączenia) i odbiór numerów KSeF.
Schedule::command('hub:ksef')->everyFiveMinutes()->withoutOverlapping();

// Masowa korespondencja do klientów: kolejna partia co minutę.
Schedule::command('hub:campaigns')->everyMinute()->withoutOverlapping();

// Wersja demo: mail o przedłużeniu (co minutę, czeka z panelu) i o wygaśnięciu (raz) do administratora i klienta.
Schedule::command('hub:demo-expiry')->everyMinute()->withoutOverlapping();

// Helpdesk: poczta ze skrzynki pomocy (IMAP) co 2 minuty, odpowiedzi z kolejki co minutę (włączniki w .env).
Schedule::command('hub:helpdesk-fetch')->everyTwoMinutes()->withoutOverlapping(10);
Schedule::command('hub:helpdesk-send')->everyMinute()->withoutOverlapping(10);
