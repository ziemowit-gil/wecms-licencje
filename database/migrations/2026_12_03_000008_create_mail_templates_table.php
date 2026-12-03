<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Szablony maili do klientów z polami {…} uzupełnianymi danymi witryny (App\Hub\MailTemplates). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('subject');
            $table->text('body');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        $now = now();
        foreach ([
            ['demo', 'Wersja demo uruchomiona', 'Nowa strona: wersja demo do obejrzenia ({domena})', <<<'TXT'
Dzień dobry,

uruchomiliśmy wersję przedwdrożeniową (demo) nowej strony. Można ją już obejrzeć pod adresem:

{adres}

Po wejściu pojawi się ekran „To jest wersja demo” z prośbą o login i hasło:

login: {login}
hasło: {haslo}

Po zalogowaniu strona działa tak jak docelowo, można swobodnie przeglądać wszystkie podstrony. Wersja demo jest niewidoczna dla wyszukiwarek, dlatego prosimy nie przekazywać danych do logowania osobom spoza organizacji.

Prosimy o uwagi do treści i wyglądu. Najprościej przysłać je w odpowiedzi na tego maila, z adresem podstrony, której dotyczą.

Pozdrawiam
{podpis}
TXT, 10],
            ['start', 'Strona uruchomiona', 'Nowa strona działa pod adresem {domena}', <<<'TXT'
Dzień dobry,

nowa strona jest już dostępna dla wszystkich pod adresem:

{adres}

Do panelu zarządzania treścią logują się Państwo na stronie {panel}. Wyszukiwarki zwykle potrzebują kilku dni, żeby pokazać nową stronę w wynikach.

W razie pytań albo problemów prosimy o odpowiedź na tego maila.

Pozdrawiam
{podpis}
TXT, 20],
            ['platnosc', 'Prośba o płatność', 'Płatność {platnosc_numer} za usługi dla {domena}', <<<'TXT'
Dzień dobry,

przesyłamy link do płatności {platnosc_numer} na kwotę {platnosc_kwota} brutto za usługi dla strony {domena}. Termin płatności: {termin}.

{platnosc_link}

Na stronie płatności można zapłacić online albo pobrać proformę do przelewu. Po zaksięgowaniu wpłaty faktura będzie do pobrania w tym samym miejscu.

Pozdrawiam
{podpis}
TXT, 30],
        ] as [$code, $name, $subject, $body, $sort]) {
            DB::table('mail_templates')->insert(compact('code', 'name', 'subject', 'body', 'sort') + ['created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_templates');
    }
};
