<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Masowa korespondencja do klientów: kampania (szablon, filtr) i jej odbiorcy (treść zaszyfrowana, stan wysyłki). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template_name');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('filters')->nullable();
            $table->string('scope', 20);          // selected | filter
            $table->string('per_site', 20);       // each | first
            $table->boolean('with_footer')->default(false);
            $table->string('status', 20)->default('sending'); // sending | done
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mail_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name');
            $table->string('email')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();   // zaszyfrowane (mogą być hasła demo)
            $table->text('html')->nullable();   // zaszyfrowane
            $table->string('status', 20);       // pending | sent | skipped | failed
            $table->string('reason', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['mail_campaign_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_campaign_recipients');
        Schema::dropIfExists('mail_campaigns');
    }
};
