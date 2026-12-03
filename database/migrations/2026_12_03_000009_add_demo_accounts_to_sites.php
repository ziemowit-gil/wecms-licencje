<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Konta demo w CMS (administrator, redaktorzy…) generowane razem z danymi wersji demo; pole {konta} w mailu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->text('demo_accounts')->nullable(); // zaszyfrowana lista: rola, e-mail, hasło, skrót
        });

        DB::table('mail_templates')->where('code', 'demo')->where('body', 'not like', '%{konta}%')->get()->each(function ($t) {
            $body = str_replace("hasło: {haslo}\n\n", "hasło: {haslo}\n\nDo panelu zarządzania treścią ({panel}) przygotowaliśmy konta z różnymi uprawnieniami, żeby można było sprawdzić, co widzi każda rola:\n\n{konta}\n\n", $t->body);
            DB::table('mail_templates')->where('id', $t->id)->update(['body' => $body, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('demo_accounts'));
    }
};
