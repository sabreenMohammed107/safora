<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The company's packaging materials (PK-001… per company): material type (PackagingType value),
     * whether it touches the food, closure system, supplier and specification. Soft-deleted like raw
     * materials.
     */
    public function up(): void
    {
        Schema::create('packaging_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('name', 150);
            $table->string('material_type', 16);
            $table->boolean('food_contact')->default(true);
            $table->string('closure_system', 150)->nullable();
            $table->string('supplier', 150)->nullable();
            $table->text('specification')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['client_id', 'code']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('packaging_materials');
    }
};
