<?php

declare(strict_types=1);

use Database\Seeders\TrainingCourseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Portal «العاملون والشهادات»: the company's employees per branch (not portal accounts), their health
     * certificates (no medical details) and training records, and the training course library (SAFORA's
     * own, `client_id` null, plus each company's). `alert_stage` remembers the last expiry warning sent
     * (30 / 7 / 0 days). The default roles get the new permissions (manager: view + manage, user: view)
     * and SAFORA's starter courses are added.
     */
    public function up(): void
    {
        Schema::create('training_courses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('code', 16);
            $table->json('name');
            $table->unsignedSmallInteger('validity_months')->nullable();
            $table->string('audience', 32)->default('optional');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['client_id', 'code']);
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('client_user_id')->nullable()->constrained('client_users')->nullOnDelete();
            $table->string('code', 16);
            $table->string('name', 150);
            $table->string('job_title', 120)->nullable();
            $table->string('category', 32);
            $table->boolean('handles_food')->default(true);
            $table->string('nationality', 80)->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('national_id')->nullable();
            $table->date('hired_on')->nullable();
            $table->boolean('is_food_safety_officer')->default(false);
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'code']);
            $table->index(['branch_id', 'active']);
        });

        Schema::create('employee_health_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('number', 64);
            $table->string('issuer', 120)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on');
            $table->string('file_path')->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('file_mime', 128)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('alert_stage')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'expires_on']);
        });

        Schema::create('employee_trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_course_id')->constrained()->restrictOnDelete();
            $table->date('trained_on');
            $table->string('provider', 150)->nullable();
            $table->string('trainer', 120)->nullable();
            $table->string('certificate_number', 64)->nullable();
            $table->string('result', 16)->default('passed');
            $table->string('score', 32)->nullable();
            $table->date('expires_on')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name', 150)->nullable();
            $table->string('file_mime', 128)->nullable();
            $table->string('session_code', 32)->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('alert_stage')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'training_course_id']);
        });

        $grants = ['branch_manager' => ['employees.view', 'employees.manage'], 'branch_user' => ['employees.view']];

        foreach (DB::table('client_roles')->whereIn('key', array_keys($grants))->get(['id', 'key', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            DB::table('client_roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique([...$permissions, ...$grants[$role->key]]))),
            ]);
        }

        (new TrainingCourseSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_trainings');
        Schema::dropIfExists('employee_health_certificates');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('training_courses');
    }
};
