<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stan instalacji (sprawdzanie HTTP/SSL), powiązanie klienta z helpdeskiem FreeScout (FeerCrm)
 * i dane do faktur (adres nabywcy, faktura w Fakturowni).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->json('health')->nullable();
            $table->timestamp('health_checked_at')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->text('address')->nullable();
            $table->string('helpdesk_code', 20)->nullable();
            $table->json('helpdesk')->nullable();
            $table->timestamp('helpdesk_synced_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->date('invoice_issued_on')->nullable();
            $table->string('invoice_external_id', 50)->nullable();
            $table->string('invoice_pdf_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['invoice_issued_on', 'invoice_external_id', 'invoice_pdf_url']));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['address', 'helpdesk_code', 'helpdesk', 'helpdesk_synced_at']));
        Schema::table('sites', fn (Blueprint $t) => $t->dropColumn(['health', 'health_checked_at']));
    }
};
