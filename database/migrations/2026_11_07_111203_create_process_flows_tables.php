<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A branch's process flow for one product: its ordered steps, each optionally of a standard step type.
     * Minimal foundation for the hazard analysis; the visual flow-diagram editor builds on these tables.
     */
    public function up(): void
    {
        Schema::create('process_flows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        Schema::create('process_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('process_flow_id')->constrained()->cascadeOnDelete();
            $table->foreignId('step_type_id')->nullable()->constrained('process_step_types')->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->json('name');
            $table->timestamps();

            $table->index(['process_flow_id', 'sequence']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('process_steps');
        Schema::dropIfExists('process_flows');
    }
};
