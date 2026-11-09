<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which hazard is expected where: a sector, optionally narrowed to one catalog product and/or one
     * process step type (null = the whole process), with default severity × likelihood and typical
     * controls. A branch's hazard analysis is pre-filled from these rows.
     */
    public function up(): void
    {
        Schema::create('hazard_associations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hazard_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('step_type_id')->nullable()->constrained('process_step_types')->restrictOnDelete();
            $table->unsignedTinyInteger('default_severity')->nullable();
            $table->unsignedTinyInteger('default_likelihood')->nullable();
            $table->unsignedTinyInteger('default_score')->nullable();
            $table->json('typical_controls')->nullable();
            $table->string('reference', 500)->nullable();
            $table->timestamps();

            $table->index(['sector_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hazard_associations');
    }
};
