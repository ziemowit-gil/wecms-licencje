<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** KSeF: stan wysyłki faktury, numer KSeF, plik XML FA(3) i jego skrót (do kodu QR). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('ksef_status', 12)->nullable();   // queued|sent|accepted|rejected
            $table->string('ksef_number', 40)->nullable();
            $table->string('ksef_session', 60)->nullable();
            $table->string('ksef_reference', 60)->nullable();
            $table->text('ksef_error')->nullable();
            $table->longText('ksef_xml')->nullable();
            $table->string('ksef_hash', 64)->nullable();     // SHA-256 pliku XML, base64url
            $table->string('ksef_env', 5)->nullable();       // test|demo|prod
            $table->timestamp('ksef_sent_at')->nullable();
            $table->timestamp('ksef_accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['ksef_status', 'ksef_number', 'ksef_session', 'ksef_reference', 'ksef_error',
                'ksef_xml', 'ksef_hash', 'ksef_env', 'ksef_sent_at', 'ksef_accepted_at']);
        });
    }
};
