<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Napis paska na górze strony demo (CMS: partials/dev-environment). Pusty = bez paska. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('demo_bar', 120)->nullable()->after('demo_login');
        });
        // Istniejące wersje demo dostają domyślny napis (tak jak do tej pory z .env CMS).
        DB::table('sites')->whereNotNull('demo_login')->update(['demo_bar' => 'Wersja demo']);
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('demo_bar'));
    }
};
