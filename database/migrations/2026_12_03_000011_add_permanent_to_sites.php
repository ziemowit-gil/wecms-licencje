<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Nasza instalacja (feer.org.pl): pełna wersja na stałe, bez licencji, odnowień i płatności. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->boolean('permanent')->default(false)->after('bip_enabled');
        });
        DB::table('sites')->whereIn('domain', ['feer.org.pl', 'www.feer.org.pl'])->update(['permanent' => true]);
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('permanent'));
    }
};
