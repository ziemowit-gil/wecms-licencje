<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** „Uruchom BIP podmiotu”: bez zaznaczenia moduł BIP w połączonym CMS pokazuje „Moduł BIP nieaktywny”. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('bip_enabled')->default(false)->after('branch');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('bip_enabled');
        });
    }
};
