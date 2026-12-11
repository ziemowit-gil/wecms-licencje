<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Treść HTML wiadomości (oczyszczona): odpowiedzi z edytora i maile przychodzące w HTML. `body` zostaje wersją tekstową. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_messages', fn (Blueprint $t) => $t->longText('body_html')->nullable()->after('body'));
    }

    public function down(): void
    {
        Schema::table('ticket_messages', fn (Blueprint $t) => $t->dropColumn('body_html'));
    }
};
