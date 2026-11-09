<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A branch's product description (HACCP principle step 2, Codex CXC 1-1969): safety characteristics,
     * shelf life, storage, intended use and consumers, distribution and labelling — one per branch and
     * product — with its composition (raw materials, optional share in %) and packaging. `version`
     * goes up on every save.
     */
    public function up(): void
    {
        Schema::create('product_descriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->decimal('ph', 4, 2)->nullable();
            $table->decimal('water_activity', 4, 3)->nullable();
            $table->decimal('moisture', 5, 2)->nullable();
            $table->text('processing')->nullable();
            $table->string('shelf_life', 120)->nullable();
            $table->string('storage_conditions', 255)->nullable();
            $table->text('intended_use')->nullable();
            $table->text('target_consumers')->nullable();
            $table->string('distribution', 255)->nullable();
            $table->text('labelling')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        Schema::create('product_description_raw_material', function (Blueprint $table) {
            $table->foreignId('product_description_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_material_id')->constrained()->cascadeOnDelete();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->primary(['product_description_id', 'raw_material_id']);
        });

        // Explicit constraint names: the generated ones exceed MySQL's 64-character limit.
        Schema::create('packaging_material_product_description', function (Blueprint $table) {
            $table->foreignId('product_description_id')->constrained(indexName: 'pmpd_product_description_fk')->cascadeOnDelete();
            $table->foreignId('packaging_material_id')->constrained(indexName: 'pmpd_packaging_material_fk')->cascadeOnDelete();

            $table->primary(['product_description_id', 'packaging_material_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packaging_material_product_description');
        Schema::dropIfExists('product_description_raw_material');
        Schema::dropIfExists('product_descriptions');
    }
};
