<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference data from the SAFORA seed workbook (docs/seed/SAFORA_Seed_v7.xlsx): storage types, each
 * product's own stages (its flow diagram — a product is a HACCP plan), the general hazard library (LH-…)
 * with its links to the Saudi hazard register (HZ-…), and the hazards expected at each stage.
 * Products gain their storage type, batch code, activity and recall example.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('storage_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->json('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('batch_code', 8)->nullable()->after('code');
            $table->foreignId('storage_type_id')->nullable()->after('sector_id')->constrained()->nullOnDelete();
            $table->json('activity')->nullable()->after('name');
            $table->json('recall_example')->nullable()->after('activity');
        });

        Schema::create('product_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24)->unique();
            $table->unsignedSmallInteger('sequence');
            $table->json('name');
            $table->foreignId('next_stage_id')->nullable()->constrained('product_stages')->nullOnDelete();
            $table->boolean('is_conditional')->default(false);
            $table->timestamps();

            $table->index(['product_id', 'sequence']);
        });

        Schema::create('general_hazards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('group', 16)->nullable()->index();
            $table->json('name');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('general_hazard_hazard', function (Blueprint $table) {
            $table->foreignId('general_hazard_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hazard_id')->constrained()->cascadeOnDelete();

            $table->primary(['general_hazard_id', 'hazard_id']);
        });

        Schema::create('stage_hazards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stage_id')->constrained('product_stages')->cascadeOnDelete();
            $table->foreignId('general_hazard_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('severity')->nullable();
            $table->unsignedTinyInteger('likelihood')->nullable();
            $table->json('control_measure')->nullable();
            $table->string('plan_class', 8)->nullable();
            $table->json('justification')->nullable();
            $table->boolean('ccp_candidate')->default(false);
            $table->timestamps();

            $table->unique(['stage_id', 'general_hazard_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stage_hazards');
        Schema::dropIfExists('general_hazard_hazard');
        Schema::dropIfExists('general_hazards');
        Schema::dropIfExists('product_stages');

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('storage_type_id');
            $table->dropColumn(['batch_code', 'activity', 'recall_example']);
        });

        Schema::dropIfExists('storage_types');
    }
};
