<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Speeds up the general hazard library (admin 15_GeneralHazards): "riskiest stages first" ordered by
 * the expression severity × likelihood, which no index can serve, so every visit sorted all ~9,700 stage
 * hazards. `score` is that product as a generated (virtual) column, indexed per general hazard; the
 * second index covers the per-hazard usage summary (counts, S/L ranges, class split) without a table read.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stage_hazards', function (Blueprint $table) {
            $table->unsignedTinyInteger('score')->nullable()->virtualAs('severity * likelihood')->after('likelihood');

            $table->index(['general_hazard_id', 'score', 'id'], 'stage_hazards_hazard_score_index');
            $table->index(['general_hazard_id', 'stage_id', 'severity', 'likelihood', 'plan_class'], 'stage_hazards_hazard_usage_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stage_hazards', function (Blueprint $table) {
            $table->dropIndex('stage_hazards_hazard_usage_index');
            $table->dropIndex('stage_hazards_hazard_score_index');
            $table->dropColumn('score');
        });
    }
};
