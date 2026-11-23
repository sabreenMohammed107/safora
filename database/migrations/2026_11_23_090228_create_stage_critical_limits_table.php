<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Critical limits of the seed workbook (sheet 06): each belongs to a stage hazard, i.e. one general hazard
 * at one product stage (stage_hazards links stages to hazards). Options sharing a card are alternatives
 * for the same limit (e.g. HTST or batch pasteurisation); the factory picks one.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stage_critical_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stage_hazard_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24)->unique();
            $table->string('card', 16)->index();
            $table->unsignedTinyInteger('option_no')->default(0);
            $table->string('control_class', 8)->nullable();
            $table->json('option_label')->nullable();
            $table->json('parameter')->nullable();
            $table->string('operator', 16)->nullable();
            $table->decimal('target_value', 12, 3)->nullable();
            $table->decimal('value2', 12, 3)->nullable();
            $table->string('unit', 32)->nullable();
            $table->string('time_operator', 8)->nullable();
            $table->decimal('time_value', 12, 3)->nullable();
            $table->string('time_unit', 16)->nullable();
            $table->string('deviation_rule', 120)->nullable();
            $table->string('operating_limit', 120)->nullable();
            $table->decimal('gauge_min', 12, 3)->nullable();
            $table->decimal('gauge_max', 12, 3)->nullable();
            $table->json('limit_text')->nullable();
            $table->string('ref_code', 32)->nullable();
            $table->json('ref_product_scope')->nullable();
            $table->string('source', 120)->nullable();
            $table->boolean('is_default')->default(false);
            $table->json('reference_note')->nullable();
            $table->json('eib_reference')->nullable();
            $table->json('monitoring')->nullable();
            $table->json('responsible')->nullable();
            $table->json('correction')->nullable();
            $table->json('verification')->nullable();
            $table->string('record_code_pattern', 64)->nullable();
            $table->json('status')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stage_critical_limits');
    }
};
