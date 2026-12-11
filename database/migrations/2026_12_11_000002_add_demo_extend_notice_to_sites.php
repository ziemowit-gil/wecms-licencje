<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mail o przedłużeniu wersji demo czeka na wysyłkę z crona (sendmail nie działa w PHP przeglądarki na s89). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->string('demo_extend_notice', 20)->nullable()->after('demo_expired_notified_at');
        });
    }

    public function down(): void
    {
        Schema::table('sites', fn (Blueprint $table) => $table->dropColumn('demo_extend_notice'));
    }
};
