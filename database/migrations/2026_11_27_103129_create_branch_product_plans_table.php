<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A branch's own copy of a product's HACCP plan (docs/html-assets/11_ClientCenter.html). A branch sees the
 * SAFORA plan (product_stages → stage_hazards → stage_critical_limits) until its first edit, which copies
 * the plan here as one snapshot: stages, hazards per stage and critical limits, keyed by their codes.
 * base_signature is the SAFORA plan's fingerprint at copy time, so a later admin change can be flagged.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('branch_product_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->string('base_signature', 40);
            $table->foreignId('updated_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branch_product_plans');
    }
};
