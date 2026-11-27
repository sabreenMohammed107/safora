<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The plan-only fields of a product's HACCP plan (5_HACCPPlans.html): document control, the product
 * description items and the raw-material recipe when it differs from the suggested one.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_plan_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('version', 32)->nullable();
            $table->string('issue_date', 32)->nullable();
            $table->string('review_cycle', 255)->nullable();
            $table->text('scope')->nullable();
            $table->text('doc_status')->nullable();
            $table->json('description')->nullable();
            $table->json('extra_rows')->nullable();
            $table->json('raw_materials')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_plan_details');
    }
};
