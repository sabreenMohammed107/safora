<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The company's raw materials and ingredients (RM-001… per company): supplier, origin, the allergens
     * they carry (Allergen values) and their specification. Soft-deleted so product descriptions that
     * used a material keep showing it.
     */
    public function up(): void
    {
        Schema::create('raw_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('name', 150);
            $table->string('supplier', 150)->nullable();
            $table->string('origin', 100)->nullable();
            $table->json('allergens');
            $table->string('storage_conditions', 255)->nullable();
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
        Schema::dropIfExists('raw_materials');
    }
};
