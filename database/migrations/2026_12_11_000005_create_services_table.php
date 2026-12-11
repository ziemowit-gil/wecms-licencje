<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usługi dodatkowe klienta poza weCMS (Nextcloud, poczta, hosting, inne): opłaty (subscriptions), płatności
 * (orders) i zgłoszenia (tickets) mogą dotyczyć witryny albo takiej usługi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20)->default('other'); // nextcloud | mail | hosting | other
            $table->string('name');
            $table->string('url')->nullable();
            $table->string('server', 50)->nullable();
            $table->string('path')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('monitor')->default(true);
            $table->json('health')->nullable();
            $table->timestamp('health_checked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('site_id')->nullable()->change();
            $table->foreignId('service_id')->nullable()->after('site_id')->constrained()->cascadeOnDelete();
        });
        Schema::table('orders', fn (Blueprint $t) => $t->foreignId('service_id')->nullable()->after('site_id')->constrained()->nullOnDelete());
        Schema::table('tickets', fn (Blueprint $t) => $t->foreignId('service_id')->nullable()->after('site_id')->constrained()->nullOnDelete());
    }

    public function down(): void
    {
        Schema::table('tickets', fn (Blueprint $t) => $t->dropConstrainedForeignId('service_id'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('service_id'));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropConstrainedForeignId('service_id'));
        Schema::dropIfExists('services');
    }
};
