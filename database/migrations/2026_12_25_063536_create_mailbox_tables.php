<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The in-app mailbox between admins, agents and client users. A thread never mixes two client companies
 * (`client_id`); people are morphs ("admin", "agent", "client_user"). Folder state is per person
 * (`mail_participants`), read receipts per message and recipient (`mail_recipients.read_at`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_threads', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('mail_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('mail_threads')->cascadeOnDelete();
            $table->string('sender_type', 32);
            $table->unsignedBigInteger('sender_id');
            $table->text('body');
            $table->boolean('important')->default(false);
            $table->json('to_label')->nullable();
            $table->json('cc_label')->nullable();
            $table->foreignId('forwarded_from_id')->nullable()->constrained('mail_messages')->nullOnDelete();
            $table->timestamps();

            $table->index(['sender_type', 'sender_id']);
        });

        Schema::create('mail_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('mail_messages')->cascadeOnDelete();
            $table->string('recipient_type', 32);
            $table->unsignedBigInteger('recipient_id');
            $table->string('kind', 4)->default('to');
            $table->timestamp('read_at')->nullable();

            $table->unique(['message_id', 'recipient_type', 'recipient_id'], 'mail_recipients_person_unique');
            $table->index(['recipient_type', 'recipient_id']);
        });

        Schema::create('mail_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thread_id')->constrained('mail_threads')->cascadeOnDelete();
            $table->string('participant_type', 32);
            $table->unsignedBigInteger('participant_id');
            $table->boolean('unread')->default(false);
            $table->boolean('important')->default(false);
            $table->boolean('has_received')->default(false);
            $table->boolean('has_sent')->default(false);
            $table->timestamp('starred_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('trashed_at')->nullable();
            $table->timestamps();

            $table->unique(['thread_id', 'participant_type', 'participant_id'], 'mail_participants_person_unique');
            $table->index(['participant_type', 'participant_id', 'trashed_at'], 'mail_participants_person_index');
        });

        Schema::create('mail_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained('mail_messages')->cascadeOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime', 128)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();
        });

        Schema::create('mail_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 32);
            $table->unsignedBigInteger('owner_id');
            $table->foreignId('thread_id')->nullable()->constrained('mail_threads')->cascadeOnDelete();
            $table->string('mode', 16)->default('new');
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->boolean('important')->default(false);
            $table->timestamps();

            $table->index(['owner_type', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_drafts');
        Schema::dropIfExists('mail_attachments');
        Schema::dropIfExists('mail_participants');
        Schema::dropIfExists('mail_recipients');
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_threads');
    }
};
