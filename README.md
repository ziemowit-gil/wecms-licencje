# weCMS: licencje i płatności

Usługa SaaS dla wszystkich instalacji weCMS: klienci, **witryny** (hosting u nas na s89 albo u klienta),
**cennik** (wersja płatna, licencje modułów, szablony, hosting, usługi), **usługi witryn** z terminami
i odnowieniami, **płatności** (przelew, opcjonalnie Przelewy24), klucze licencyjne weCMS i API dla CMS.

## Jak CMS łączy się z usługą

1. W panelu: Witryny → Dodaj witrynę → „Wygeneruj token API”.
2. W CMS (moduł „Licencje i płatności”, System → Licencje i płatności) wklej token — albo
   `WECMS_HUB_TOKEN=…` w `.env` instalacji.
3. CMS raz dziennie (i po kliknięciu „Odśwież”) woła `POST /api/v1/sites/sync` z tokenem: wysyła wersję,
   edycję, aktywne moduły, szablon; dostaje usługi, płatności do zrobienia, cennik, aktualny klucz WCMS
   (wersja płatna) i klucze modułów (np. Darowizny) — klient niczego nie wkleja ręcznie.
4. Zakup/odnowienie z CMS: `POST /api/v1/orders` → link do strony płatności `/platnosc/{token}`.
   Opłacenie (ręcznie w panelu albo powiadomieniem P24) przedłuża usługi i wystawia nowy klucz.

API: `POST /api/v1/sites/sync`, `POST /api/v1/orders` (Bearer token witryny),
`POST /api/v1/modules/{moduł}/check` (klucz modułu, np. Darowizny), `POST /api/v1/licenses/check` (klucz WCMS),
`POST /api/v1/p24/notify`. Odnowienia: `php artisan hub:renewals` (codziennie z harmonogramu).

Konfiguracja (`.env`): `HUB_BANK_RECIPIENT`, `HUB_BANK_ACCOUNT`, `HUB_BANK_ADDRESS`, `HUB_CONTACT_EMAIL`,
`HUB_NOTIFY_CUSTOMERS`, `HUB_RENEWAL_DAYS`, `HUB_PAYMENT_DAYS`, `P24_MERCHANT_ID`, `P24_POS_ID`, `P24_CRC`,
`P24_API_KEY`, `P24_SANDBOX`, `HUB_PUBLIC_TOKENS` (domyślnie włączona strona `/darmowy-token`). Usługa może działać pod dowolną domeną na naszym serwerze — wtedy zmień
`APP_URL` i `WECMS_HUB_URL` w instalacjach.

**Wersja bezpłatna:** publiczna strona `/darmowy-token` — organizacja podaje nazwę, e-mail i domenę, dostaje
token witryny (hosting „u klienta”, notatka „Wersja bezpłatna”). Domena już w rejestrze = odmowa (nowy token
wydaje tylko administrator). Pułapka na boty i limit 5 prób na 10 minut.

**Logowanie do panelu CMS:** na stronie witryny przycisk „Zaloguj do panelu CMS”. Usługa tworzy link
`https://<domena>/wecms-hub/sso?t=…` ważny 60 s: `base64url(json).base64url(hmac_sha256)`, kluczem HMAC jest
`sha256(token witryny)` (usługa zna tylko skrót, CMS liczy go z tokenu). CMS sprawdza podpis, host, termin
i jednorazowość, loguje administratora o tym samym e-mailu co osoba w usłudze, inaczej pierwszego aktywnego.

**Stan instalacji:** `hub:check-sites` (co godzinę) sprawdza stronę z zewnątrz (kod HTTP, czas, certyfikat SSL);
razem z raportem CMS (wersja weCMS, PHP, ostatni kontakt) daje listę „Wymaga uwagi” na pulpicie i kolumnę „Stan”
w witrynach. `HUB_LATEST_CMS_VERSION` (puste = najwyższa zgłoszona), `HUB_MIN_PHP`, `HUB_SSL_WARN_DAYS`.

**Faktury:** proforma i faktura jako dokument do druku/PDF pod `/platnosc/{token}/dokument/proforma|faktura`.
Po opłaceniu faktura wystawia się sama (`HUB_INVOICES_AUTO`): lokalnie z numerem `FSP/CMS/nr/rok` (prefiks `HUB_INVOICE_PREFIX`) (dane sprzedawcy
`HUB_SELLER_NAME`, `HUB_SELLER_ADDRESS`, `HUB_SELLER_NIP`, `HUB_SELLER_PLACE`, `HUB_SELLER_VAT_NOTE`) albo w Fakturowni
(`FAKTUROWNIA_DOMAIN`, `FAKTUROWNIA_API_TOKEN`; KSeF konfiguruje się w Fakturowni). Adres nabywcy: pole „Adres” klienta.

**Zestawienie witryny:** przycisk „Zestawienie” na stronie witryny (`/witryny/{id}/zestawienie`) — ustawienia instalacji
(wersja, szablon, PHP, BIP), moduły włączone w CMS (z raportu `module_names`), usługi i licencje, z cenami i sumą roczną
albo bez (`?ceny=0`), z danymi wejścia do wersji demo albo bez (`?dostep=0`); do druku/PDF.

**Wersja demo:** zamiast HTTP Basic moduł `wecms_hub` w CMS pokazuje stronę „To jest wersja demo” z loginem i hasłem.
Dane ustawia się na stronie witryny (karta „Wersja demo”): hasło zaszyfrowane w bazie (do pokazania), do CMS idzie skrót
bcrypt w odpowiedzi synchronizacji (`demo`). Po zapisie usługa wysyła do CMS podpisany, jednorazowy sygnał
`/wecms-hub/sync-now` (HMAC jak przy logowaniu), więc zmiana działa od razu. Bez danych z usługi CMS bierze
`WECMS_DEMO_LOGIN` / `WECMS_DEMO_PASSWORD` z `.env`.

**KSeF (API 2.0):** faktury lokalne trafiają do KSeF od razu po wystawieniu (FA(3), sesja interaktywna, uwierzytelnienie
tokenem KSeF). Ustaw `KSEF_ENABLED=true`, `KSEF_ENV` (`test`, `demo`, `prod`), `KSEF_TOKEN` (token z Aplikacji Podatnika
KSeF z uprawnieniem do wystawiania faktur, dla `HUB_SELLER_NIP`). Stan, numer KSeF i błąd są na stronie płatności
(przycisk „Wyślij do KSeF”); `hub:ksef` co 5 minut ponawia wysyłkę po błędzie połączenia i odbiera numery KSeF.
Faktura (wizualizacja) ma kod QR KSeF (KOD I) z numerem KSeF. Stawka 0 w pozycjach = zwolnienie „zw”
(podstawa z `HUB_SELLER_VAT_NOTE`). Do sprawdzenia integracji na środowisku testowym: `php artisan hub:ksef-test-token`
(certyfikat samopodpisany + XAdES, losowy NIP, token zapisany do pliku). Testy sprawdzają XML schematem MF
(`resources/ksef/`).

**Helpdesk:** `hub:helpdesk-sync` (co 15 min) czyta z FreeScout/FeerCrm `GET /klienci-api/hub/klienci`
(`HUB_HELPDESK_URL`, `HUB_HELPDESK_TOKEN` = `FEERCRM_HUB_TOKEN` w FreeScout). Klient łączy się po numerze (K-01),
NIP, e-mailu albo domenie witryny; na karcie klienta otwarte zgłoszenia, na pulpicie ich liczba.

## Logowanie przez Logto (FEER SSO)

Przycisk „Zaloguj się przez FEER SSO” na stronie logowania (OIDC + PKCE, `App\Hub\Logto`). Wchodzi tylko istniejący użytkownik panelu z tym samym, potwierdzonym e-mailem w Logto; nowych kont nie zakłada. W `.env`: `LOGTO_ISSUER` (np. `https://logto.feer.org.pl/oidc`), `LOGTO_CLIENT_ID`, `LOGTO_CLIENT_SECRET`; adres powrotu w aplikacji Logto: `{APP_URL}/logowanie/logto/powrot`. Logowanie hasłem zostaje pod „Logowanie hasłem panelu”; `HUB_PASSWORD_LOGIN=false` je wyłącza.

## Szablony maili

Menu Szablony maili: szablony z polami w nawiasach klamrowych (`{adres}`, `{login}`, `{haslo}`, `{platnosc_link}`, `{podpis}` i inne, lista w formularzu). Na stronie witryny karta „Maile do klienta” daje gotowy mail z danymi tej witryny: do skopiowania albo otwarcia w programie pocztowym (mailto na adres klienta). Pola bez danych zostają w nawiasach, a panel je wypisuje. Startowe szablony (migracja `create_mail_templates_table`): wersja demo uruchomiona, strona uruchomiona, prośba o płatność.

## Klienci: filtry i masowa korespondencja (mikro-CRM)

Lista klientów ma filtry (`App\Hub\CustomerFilter`): szukaj (nazwa, e-mail, NIP, osoba), hosting, serwer, edycja CMS (z ostatniego raportu witryny: darmowa / płatna / nieznana), aktywna usługa z cennika, usługa wygasająca w ciągu N dni, płatności (do zapłaty / po terminie), wersja demo (włączona / wyłączona / brak), z adresem e-mail lub bez. Filtry witryn wybierają klientów z co najmniej jedną pasującą witryną; mail dostają tylko pasujące witryny.

Wysyłka: zaznacz klientów albo weź wszystkich z filtra, wybierz szablon i co robić przy kilku witrynach (osobny mail na każdą albo jeden na klienta). Panel pokazuje podgląd maila pierwszego odbiorcy, liczbę maili i listę pominiętych z powodem (brak e-maila, brak witryny, brak danych dla pól `{…}`). Wysyłka wymaga zaznaczenia potwierdzenia; gdy liczba odbiorców zmieniła się od podglądu, panel wraca do podglądu. Pierwsza partia (`HUB_CAMPAIGN_BATCH`, domyślnie 20) wychodzi od razu, kolejne co minutę z harmonogramu (`hub:campaigns`); na stronie wysyłki jest też „Wyślij następną partię teraz”.

Historia: menu Korespondencja (wysyłka: szablon, filtr, kto, wynik, odbiorcy ze stanem), na stronie klienta „Korespondencja z panelu”, a w dzienniku (`Activity`) wpis przy kliencie dla każdego wysłanego maila. Treści maili są w bazie zaszyfrowane (mogą zawierać hasła demo).

Stopka: maile wysyłane automatycznie (odnowienia) mają stopkę `App\Hub\SystemMail::FOOTER`. Masowe maile z panelu wysyła i podpisuje człowiek (`{podpis}`), więc domyślnie są bez tej stopki, a odpowiedź klienta trafia na adres zalogowanego użytkownika (Reply-To). Stopkę można dodać polem w podglądzie.

Poczta: bez skonfigurowanej poczty (`MAIL_MAILER=log`) podgląd ostrzega, że maile trafią tylko do dziennika. Do prawdziwej wysyłki ustaw w `.env` `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, potem `php84 artisan config:cache`.

## Cennik: netto i brutto

Cennik pokazuje cenę netto, stawkę VAT i brutto. W formularzu cenę można wpisać netto albo brutto (przełącznik „Cenę wpisuję jako”); w bazie zawsze jest netto (`price_net`); cenę wpisaną brutto panel przelicza na netto według stawki VAT, z zaokrągleniem do grosza.

## Klucze weCMS

## Jak to działa

- Klucz `WCMS-…` to JSON (domena, edycja, termin, notatka) podpisany kluczem prywatnym RSA.
  Instalacja weCMS sprawdza podpis kluczem publicznym (`LICENSE_PUBLIC_KEY`) — offline, bez łączenia z panelem.
- Edycja `free` = wersja darmowa, każda inna (`standard`, `premium`, `municipality`) = płatna
  (patrz `App\Support\Edition` w feer-web). feer.org.pl zawsze ma pełną wersję, bez klucza.
- Unieważnienie i zastąpienie widać tylko w panelu i w API `POST /api/v1/licenses/check` —
  podpisany klucz sam w sobie jest ważny do daty w nim zapisanej.

## Wdrożenie na MyDevil (cmslicense.feer.org.pl)

```bash
devil www add cmslicense.feer.org.pl php
git clone https://github.com/ziemowit-gil/wecms-licencje.git ~/wecms-licencje
bash ~/wecms-licencje/deploy/mydevil.sh cmslicense.feer.org.pl
```

Skrypt ustawia PHP 8.4, podpina `public_html` pod `public/`, instaluje zależności, tworzy `.env`,
bazę SQLite i klucz do podpisywania. Aktualizacja: `git pull && bash deploy/mydevil.sh`.
Rekord A domeny musi wskazywać na IP serwera (`devil vhost list public`), potem
`devil ssl www add <IP> le le cmslicense.feer.org.pl`.

## Wdrożenie na innym hostingu

```bash
git clone https://github.com/ziemowit-gil/wecms-licencje.git
cd wecms-licencje
composer84 install --no-dev --optimize-autoloader
cp .env.example .env            # APP_URL=https://cmslicense.feer.org.pl, APP_ENV=production, APP_DEBUG=false
php84 artisan key:generate
touch database/database.sqlite
php84 artisan migrate --force
php84 artisan licencje:keypair  # albo wgraj istniejący klucz prywatny i ustaw LICENSE_PRIVATE_KEY_PATH
php84 artisan licencje:user admin@example.org --name="Imię Nazwisko"
php84 artisan config:cache && php84 artisan route:cache && php84 artisan view:cache
```

Katalog domeny ma wskazywać na `public/`. Linię `LICENSE_PUBLIC_KEY=…` dla instalacji weCMS
pokazuje panel w zakładce **Ustawienia** (i polecenie `licencje:keypair`).

**Kopia zapasowa:** klucz prywatny i `database/database.sqlite`. Utrata klucza prywatnego oznacza,
że nowe klucze nie będą pasować do instalacji z dotychczasowym `LICENSE_PUBLIC_KEY`.

## Testy

```bash
php artisan test
```
