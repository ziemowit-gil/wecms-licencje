<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Usługa SaaS dla instalacji weCMS: witryny (z hostingiem u nas na s89 albo u klienta), cennik,
 * usługi witryny (licencje modułów, wersja płatna, hosting) i płatności (zamówienia z pozycjami).
 * Kwoty w groszach.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('domain')->unique();
            $table->string('hosting', 10)->default('own'); // own = u nas, client = u klienta
            $table->string('server', 50)->nullable();       // np. s89
            $table->string('path')->nullable();             // katalog aplikacji na serwerze
            $table->string('branch', 50)->nullable();       // gałąź weCMS
            $table->char('api_token_hash', 64)->nullable()->unique();
            $table->string('token_hint', 8)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('last_report')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('type', 20);                  // edition|module|template|hosting|service
            $table->string('feature', 50)->nullable();   // edycja klucza WCMS albo identyfikator modułu
            $table->string('plan', 20)->nullable();      // plan modułu (basic|pro)
            $table->text('description')->nullable();
            $table->unsignedInteger('price_net')->nullable(); // null = cena do ustalenia
            $table->unsignedTinyInteger('vat_rate')->default(23);
            $table->string('period', 10)->default('year'); // year|month|once
            $table->boolean('orderable')->default(true);   // czy klient może zamówić z panelu CMS
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('expires_on')->nullable();
            $table->unsignedInteger('price_net')->nullable(); // cena indywidualna; null = z cennika
            $table->string('module_key', 80)->nullable()->unique();
            $table->foreignId('license_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('pending'); // pending|paid|cancelled
            $table->string('source', 10)->default('panel');   // panel|cms|auto
            $table->unsignedInteger('total_net')->default(0);
            $table->unsignedInteger('total_gross')->default(0);
            $table->date('due_on')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_method', 20)->nullable(); // transfer|p24|other
            $table->string('invoice_number', 50)->nullable();
            $table->char('pay_token', 40)->unique();
            $table->string('p24_session_id', 100)->nullable()->unique();
            $table->string('p24_order_id', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedInteger('unit_net');
            $table->unsignedTinyInteger('vat_rate')->default(23);
            $table->timestamps();
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->foreignId('site_id')->nullable()->after('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->after('site_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
            $table->dropConstrainedForeignId('site_id');
        });
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('products');
        Schema::dropIfExists('sites');
    }
};
