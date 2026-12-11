<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Helpdesk: zgłoszenia, wiadomości (przychodzące, odpowiedzi w kolejce, notatki), załączniki, stan skrzynki IMAP. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->string('status', 10)->default('open'); // open | pending | closed
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->string('requester_email')->index();
            $table->string('requester_name')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'last_message_at']);
        });

        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // incoming | reply | auto | note
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_email')->nullable();
            $table->string('from_name')->nullable();
            $table->string('to_email')->nullable();
            $table->text('cc')->nullable();
            $table->string('subject')->nullable();
            $table->longText('body');
            $table->string('message_id')->nullable()->index();
            $table->string('in_reply_to')->nullable();
            $table->text('references')->nullable();
            $table->string('delivery', 10)->nullable(); // queued | sent | failed (tylko reply/auto)
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['delivery', 'id']);
        });

        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_message_id')->constrained()->cascadeOnDelete();
            $table->string('filename');
            $table->string('mime', 120)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('helpdesk_mailbox_state', function (Blueprint $table) {
            $table->id();
            $table->string('folder', 100)->unique();
            $table->unsignedBigInteger('uidvalidity')->default(0);
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('helpdesk_mailbox_state');
    }
};
