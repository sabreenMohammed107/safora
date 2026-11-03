<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Client-side PRP data (Sprint 7, 04_DATA_MODEL.md §2). Records and form headers belong to one
     * branch; the program customisation and its revision log belong to the company. Records keep the
     * form's code as well as its id, so they stay readable if the form is deleted (soft) later.
     */
    public function up(): void
    {
        Schema::create('haccp_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('form_id')->constrained('haccp_forms')->restrictOnDelete();
            $table->string('form_code', 24);
            $table->date('record_date')->nullable();
            $table->json('data');
            $table->string('status', 16);
            $table->boolean('nonconforming')->default(false);
            $table->boolean('open_nc')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'form_id', 'record_date']);
            $table->index(['client_id', 'branch_id', 'open_nc']);
        });

        Schema::create('haccp_form_headers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('form_id')->constrained('haccp_forms')->cascadeOnDelete();
            $table->json('header');
            $table->foreignId('updated_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'form_id']);
        });

        Schema::create('haccp_program_customs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('haccp_programs')->cascadeOnDelete();
            $table->json('fields');
            $table->string('status', 24);
            $table->unsignedSmallInteger('version')->default(1);
            $table->json('review')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'program_id']);
        });

        Schema::create('haccp_program_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('haccp_programs')->cascadeOnDelete();
            $table->unsignedSmallInteger('version');
            $table->string('action', 24);
            $table->string('status', 24)->nullable();
            $table->string('person');
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['client_id', 'program_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('haccp_program_revisions');
        Schema::dropIfExists('haccp_program_customs');
        Schema::dropIfExists('haccp_form_headers');
        Schema::dropIfExists('haccp_records');
    }
};
