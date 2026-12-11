<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Termin ważności wersji demo (ostatni dzień dostępu) i znacznik wysłanego maila o wygaśnięciu. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->date('demo_until')->nullable()->after('demo_bar');
            $table->timestamp('demo_expired_notified_at')->nullable()->after('demo_until');
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn(['demo_until', 'demo_expired_notified_at']));
    }
};
