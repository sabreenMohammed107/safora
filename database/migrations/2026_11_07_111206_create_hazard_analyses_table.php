<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A branch's hazard analysis checklist: one row per hazard at a flow step (step null = the whole
     * process), scored severity × likelihood and classified CCP / OPRP / PRP by the HACCP team. Rows
     * pre-filled from the library keep their association; client edits are never overwritten.
     */
    public function up(): void
    {
        Schema::create('hazard_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('process_flow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('process_step_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('hazard_id')->constrained()->restrictOnDelete();
            $table->foreignId('hazard_association_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('severity')->nullable();
            $table->unsignedTinyInteger('likelihood')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->text('control_measures')->nullable();
            $table->string('decision', 16)->nullable();
            $table->text('justification')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'branch_id']);
            $table->index(['process_flow_id', 'process_step_id', 'hazard_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hazard_analyses');
    }
};
