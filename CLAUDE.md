# weCMS: licencje i płatności (usługa SaaS)

Witryny (hosting own/s89 albo client), cennik (`products`), usługi witryn (`subscriptions`, module_key dla modułów z osobną licencją),
płatności (`orders`/`order_items`, `App\Hub\OrderService::markPaid` przedłuża usługi i wystawia klucz WCMS), API dla modułu
CMS `wecms_hub` (feer-web, gałąź kreatywni): `api/v1/sites/sync`, `api/v1/orders`, `api/v1/modules/{m}/check`. Kwoty w groszach.

Laravel 13, SQLite, bez kroku budowania front-endu (CSS w `public/css/panel.css`).
Docelowo: https://cmslicense.feer.org.pl (hosting z `php84`).

- Wystawia klucze licencyjne weCMS. Format klucza (`app/Licensing/LicenseKey.php`) MUSI zgadzać się
  z `App\Support\LicenseValidator` w repo feer-web — test `test_key_format_matches_wecms_validator`
  sprawdza to na żywym pliku z `../feer-web`.
- Klucz to podpisany payload (RSA SHA-256): raz wystawionego nie zmieniamy. Przedłużenie/zmiana edycji
  = nowy wiersz `licenses`, stary dostaje `replaced_by_id`.
- Klucz prywatny: `LICENSE_PRIVATE_KEY_PATH` (domyślnie `storage/app/private/license-private.pem`).
  Nigdy w repo. Nowy klucz prywatny unieważnia wszystkie wydane licencje.
- Brak rejestracji — konta: `php artisan licencje:user email --name=…`.
- UI po polsku, WCAG (etykiety, aria-describedby dla błędów, kontrast ≥ 4,5:1), płasko, kolory FEER.
- Commity: Conventional Commits po polsku, bez linii Co-Authored-By.

## Usługi dodatkowe (od 11.12.2026)

- Usługi klientów poza weCMS (Nextcloud, poczta, hosting, inna): model `Service` (tabela `services`), panel `/uslugi-dodatkowe` (trasy `services.*`), karta klienta „Usługi dodatkowe”.
- Opłaty to zwykłe `subscriptions` z `service_id` zamiast `site_id` (site_id jest nullable). Zamówienia mają `orders.service_id`, a `OrderService::create()` przyjmuje `Site|Service`. `hub:renewals` grupuje odnowienia po witrynie albo usłudze. `syncEditionLicense` dotyczy tylko witryn.
- `hub:check-sites` sprawdza też usługi z `monitor=true` (`ServiceHealth`: HTTP, SSL, a dla Nextclouda `status.php`: wersja, konserwacja, needsDbUpgrade). Problemy trafiają na pulpit do sekcji „Wymaga uwagi”.
- Zgłoszenia mają `tickets.service_id` (pole „Usługa dodatkowa” w przypisaniu). Filtr klientów `extra` (any albo rodzaj). Pole mailingu `{usluga}` to lista usług klienta z adresami.

## Helpdesk (od 11.12.2026)

Zgłoszenia ze skrzynki pomocy (`tickets`, `ticket_messages`, `ticket_attachments`, `helpdesk_mailbox_state`), panel `/helpdesk`.
- Poczta: `hub:helpdesk-fetch` (co 2 min, `App\Hub\Tickets\Inbox` + `ImapMailbox` na ext-imap, parser `MimeMessage`). Pierwsze
  uruchomienie bez `--od=RRRR-MM-DD` tylko zapamiętuje ostatni UID. Wątek: In-Reply-To/References → `[#123]` w temacie (ten sam
  nadawca/domena/klient) → „Re:” tego nadawcy z 30 dni. Klient: wcześniejsze zgłoszenie z adresu → `customers.email` → domena witryny.
- Wysyłka tylko z crona: `hub:helpdesk-send` (`Outbox`, kolejka `ticket_messages.delivery`), bo PHP strony na s89 nie ma proc_open.
- Odpowiedzi i notatki w CKEditor 5 (41.4.2, lokalnie `public/vendor/ckeditor5`, ta sama wersja co feer-web, bez CDN). HTML przez
  `HtmlSanitizer` (lista znaczników, bez obrazków i on*), `body_html` + `body` (tekst); mail multipart HTML + tekst.
- Włączniki `HELPDESK_FETCH_ENABLED`, `HELPDESK_SEND_ENABLED` (config/helpdesk.php). Testy: `HelpdeskTest` (IMAP = atrapa `Mailbox`).
- Stare wiązanie z FreeScout (`App\Hub\Helpdesk`, `hub:helpdesk-sync`) zostaje jako „Historia w FreeScout” na karcie klienta.
