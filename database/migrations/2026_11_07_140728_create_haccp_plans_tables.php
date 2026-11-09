<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The branch's HACCP plan per product, built step by step from its team, product description, flow
     * and hazard analysis (Codex CXC 1-1969, 12 steps):
     *  - hazard_analyses.decision_answers: the decision-tree answers (q1–q4) behind a row's decision;
     *  - haccp_plans: one per branch and product, draft or approved (version raised on each approval);
     *  - haccp_plan_controls: the control plan of each CCP / OPRP row (limit, monitoring, corrective
     *    action, verification, records);
     *  - ccp_readings: monitoring readings, checked against the linked critical limit.
     */
    public function up(): void
    {
        Schema::table('hazard_analyses', function (Blueprint $table) {
            $table->json('decision_answers')->nullable()->after('decision');
        });

        Schema::create('haccp_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('draft');
            $table->unsignedSmallInteger('version')->default(0);
            $table->text('scope')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note', 500)->nullable();
            $table->date('review_due_on')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        Schema::create('haccp_plan_controls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('haccp_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hazard_analysis_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('critical_limit_id')->nullable()->constrained('haccp_critical_limits')->nullOnDelete();
            $table->string('limit_text', 500)->nullable();
            $table->string('monitoring_what', 500)->nullable();
            $table->string('monitoring_how', 500)->nullable();
            $table->string('monitoring_frequency', 120)->nullable();
            $table->foreignId('responsible_member_id')->nullable()->constrained('haccp_team_members')->nullOnDelete();
            $table->text('corrective_action')->nullable();
            $table->text('verification')->nullable();
            $table->string('records', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('ccp_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('haccp_plan_control_id')->constrained()->cascadeOnDelete();
            $table->decimal('value', 12, 4)->nullable();
            $table->string('observation', 255)->nullable();
            $table->boolean('within_limit')->nullable();
            $table->text('corrective_action')->nullable();
            $table->timestamp('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->index(['haccp_plan_control_id', 'recorded_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ccp_readings');
        Schema::dropIfExists('haccp_plan_controls');
        Schema::dropIfExists('haccp_plans');

        Schema::table('hazard_analyses', function (Blueprint $table) {
            $table->dropColumn('decision_answers');
        });
    }
};
