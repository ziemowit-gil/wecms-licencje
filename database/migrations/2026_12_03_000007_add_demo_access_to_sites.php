<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wersja demo witryny: strona „To jest wersja demo” z loginem i hasłem w CMS (zamiast HTTP Basic).
 * Hasło zaszyfrowane (do pokazania w zestawieniu) i skrót bcrypt (wysyłany do CMS przy synchronizacji).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('demo_enabled')->default(false);
            $table->string('demo_login', 100)->nullable();
            $table->text('demo_password')->nullable();
            $table->string('demo_password_hash')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['demo_enabled', 'demo_login', 'demo_password', 'demo_password_hash']);
        });
    }
};
