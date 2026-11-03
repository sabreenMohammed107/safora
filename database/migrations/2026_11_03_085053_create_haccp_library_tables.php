<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * HACCP libraries managed by the admin (Sprint 6, 04_DATA_MODEL.md §2): critical limits, the CCP/OPRP
     * library built on them, HACCP plan templates (13 sections: per-product content here, shared sections
     * in haccp_plan_refs) and traceability products. Branches link to these in Sprint 8. Every text a user
     * reads is a translatable JSON column; library rows are soft-deleted so later links and records survive.
     */
    public function up(): void
    {
        Schema::create('haccp_critical_limits', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('sector', 64)->index();
            $table->json('product');
            $table->json('step');
            $table->string('control_class', 32)->index();
            $table->json('parameter');
            $table->string('operator', 16);
            $table->decimal('value_min', 12, 4)->nullable();
            $table->decimal('value_max', 12, 4)->nullable();
            $table->string('unit', 32)->nullable();
            $table->decimal('time_value', 10, 2)->nullable();
            $table->string('time_unit', 8)->nullable();
            $table->string('hazard_class', 2)->nullable();
            $table->string('hazard_code', 16)->nullable();
            $table->json('hazard_name')->nullable();
            $table->json('critical_text');
            $table->json('note')->nullable();
            $table->string('reference', 500)->nullable();
            $table->string('effective', 255)->nullable();
            $table->boolean('validation_required')->default(false);
            $table->string('auto_use', 100)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('haccp_control_points', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('control_class', 16)->index();
            $table->foreignId('critical_limit_id')->nullable()->constrained('haccp_critical_limits')->nullOnDelete();
            $table->json('step');
            $table->string('hazard_code', 16)->nullable();
            $table->unsignedTinyInteger('severity')->nullable();
            $table->unsignedTinyInteger('likelihood')->nullable();
            $table->json('decision')->nullable();
            $table->json('monitoring');
            $table->boolean('flow_confirmed')->default(false);
            $table->boolean('limit_validated')->default(false);
            $table->string('status', 16)->default('draft')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('haccp_plan_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->json('name');
            $table->string('icon', 64);
            $table->string('doc_no', 32);
            $table->string('version', 8)->default('01');
            $table->date('issue_date')->nullable();
            $table->json('review_cycle')->nullable();
            $table->json('scope')->nullable();
            $table->json('doc_status')->nullable();
            $table->json('product');
            $table->json('flow');
            $table->json('hazards');
            $table->json('ccps');
            $table->json('oprps');
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('haccp_plan_refs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->json('data');
            $table->timestamps();
        });

        Schema::create('haccp_trace_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->json('name');
            $table->json('category')->nullable();
            $table->json('notes')->nullable();
            $table->json('sample_records');
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('haccp_trace_templates');
        Schema::dropIfExists('haccp_plan_refs');
        Schema::dropIfExists('haccp_plan_templates');
        Schema::dropIfExists('haccp_control_points');
        Schema::dropIfExists('haccp_critical_limits');
    }
};
