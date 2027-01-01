<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Daily CCP / OPRP monitoring (portal «المراقبة اليومية»): the quality officer's rounds and readings
 * against the branch plans' critical limits, the product decisions after a deviation, and the optional
 * manager sign-off. Also: a default measuring frequency on the library limits, the company's sign-off
 * choice, the branch's round times, extra branches for a member (a quality officer may cover several),
 * and the default «مسؤول الجودة» role.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const array GRANTS = [
        'branch_manager' => ['monitoring.view', 'monitoring.manage'],
        'branch_user' => ['monitoring.view'],
    ];

    /** @var list<string> */
    private const array OFFICER = [
        'records.view', 'records.create', 'records.edit', 'prp.access', 'critical_limits.record', 'iso.access',
        'violations.report', 'employees.view', 'monitoring.view', 'monitoring.record',
    ];

    public function up(): void
    {
        Schema::table('stage_critical_limits', function (Blueprint $table) {
            $table->string('monitoring_frequency', 16)->nullable()->after('verification');
            $table->unsignedTinyInteger('monitoring_hours')->nullable()->after('monitoring_frequency');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('monitoring_approval', 8)->nullable();
            $table->unsignedTinyInteger('monitoring_approval_day')->nullable();
        });

        Schema::table('client_branches', function (Blueprint $table) {
            $table->json('monitoring_rounds')->nullable();
            $table->unsignedSmallInteger('monitoring_late_minutes')->nullable();
            $table->foreignId('monitoring_officer_id')->nullable()->constrained('client_users')->nullOnDelete();
        });

        Schema::table('client_users', function (Blueprint $table) {
            $table->json('extra_branch_ids')->nullable()->after('branch_id');
        });

        Schema::create('monitoring_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('stage_code', 32);
            $table->string('hazard_code', 32);
            $table->boolean('active')->default(true);
            $table->string('frequency', 16)->nullable();
            $table->unsignedTinyInteger('hours')->nullable();
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->foreignId('officer_id')->nullable()->constrained('client_users')->nullOnDelete();
            $table->string('location', 100)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'product_id', 'stage_code', 'hazard_code'], 'monitoring_points_unique');
        });

        Schema::create('monitoring_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('stage_code', 32);
            $table->string('hazard_code', 32);
            $table->string('limit_code', 32)->nullable();
            $table->string('cls', 8);
            $table->json('limit');
            $table->decimal('value', 12, 3)->nullable();
            $table->decimal('time_value', 12, 3)->nullable();
            $table->boolean('conforms')->nullable();
            $table->boolean('within_limit');
            $table->string('batch', 64)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->string('round_code', 24)->nullable();
            $table->dateTime('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->text('immediate_action')->nullable();
            $table->string('disposition', 12)->nullable();
            $table->string('quantity', 64)->nullable();
            $table->string('release_disposition', 12)->nullable();
            $table->text('release_note')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->text('manager_note')->nullable();
            $table->foreignId('noted_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamp('noted_at')->nullable();
            $table->json('corrections')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'code']);
            $table->index(['branch_id', 'recorded_at']);
            $table->index(['branch_id', 'product_id', 'stage_code', 'hazard_code', 'recorded_at'], 'monitoring_readings_point');
            $table->index(['branch_id', 'disposition', 'released_at']);
        });

        Schema::create('monitoring_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->string('period', 8);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('summary');
            $table->text('note')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamps();

            $table->unique(['branch_id', 'starts_on', 'ends_on']);
        });

        // One row per alert sent, so the 15-minute run never sends the same one twice.
        Schema::create('monitoring_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('ref', 40);
            $table->unsignedTinyInteger('stage')->default(1);
            $table->timestamp('sent_at');

            $table->unique(['branch_id', 'kind', 'ref', 'stage']);
        });

        foreach (DB::table('client_roles')->whereIn('key', array_keys(self::GRANTS))->get(['id', 'key', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            DB::table('client_roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique([...$permissions, ...self::GRANTS[$role->key]]))),
            ]);
        }

        $now = now();
        $withOfficer = DB::table('client_roles')->where('key', 'quality_officer')->pluck('client_id');

        foreach (DB::table('clients')->whereNotIn('id', $withOfficer)->pluck('id') as $clientId) {
            DB::table('client_roles')->insert([
                'client_id' => $clientId,
                'key' => 'quality_officer',
                'name' => 'مسؤول الجودة',
                'name_en' => 'Quality officer',
                'permissions' => json_encode(self::OFFICER),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('client_roles')->where('key', 'quality_officer')->whereNotExists(
            fn ($query) => $query->from('client_users')->whereColumn('client_users.client_role_id', 'client_roles.id'),
        )->delete();

        Schema::dropIfExists('monitoring_alerts');
        Schema::dropIfExists('monitoring_approvals');
        Schema::dropIfExists('monitoring_readings');
        Schema::dropIfExists('monitoring_points');

        Schema::table('client_users', fn (Blueprint $table) => $table->dropColumn('extra_branch_ids'));
        Schema::table('client_branches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('monitoring_officer_id');
            $table->dropColumn(['monitoring_rounds', 'monitoring_late_minutes']);
        });
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['monitoring_approval', 'monitoring_approval_day']));
        Schema::table('stage_critical_limits', fn (Blueprint $table) => $table->dropColumn(['monitoring_frequency', 'monitoring_hours']));
    }
};
