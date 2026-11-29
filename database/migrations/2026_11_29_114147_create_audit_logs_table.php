<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The system-wide audit trail: sign-ins, registrations and every insert, update and delete of a model,
 * by admins and portal users alike. Rows are append-only; no foreign keys, so entries outlive their subject.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('area', 16)->nullable();
            $table->nullableMorphs('actor');
            $table->string('actor_name')->nullable();
            $table->string('impersonator_name')->nullable();
            $table->string('event', 32);
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('method', 8)->nullable();
            $table->string('url', 2048)->nullable();
            $table->uuid('batch')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['event', 'created_at']);
            $table->index(['client_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('batch');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
