<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Portal «المخالفات»: an employee reports a violation (with photos / videos), the branch manager
     * records the corrective action taken outside the system. The default client roles get the new
     * permissions (manager: report + manage, user: report).
     */
    public function up(): void
    {
        Schema::create('violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->string('code', 16);
            $table->string('violator_number', 64);
            $table->dateTime('occurred_at');
            $table->string('location');
            $table->text('description');
            $table->text('immediate_action')->nullable();
            $table->json('media')->nullable();
            $table->string('status', 16)->default('open');
            $table->foreignId('reported_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->text('corrective_action')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['client_id', 'code']);
            $table->index(['branch_id', 'status']);
        });

        $grants = ['branch_manager' => ['violations.report', 'violations.manage'], 'branch_user' => ['violations.report']];

        foreach (DB::table('client_roles')->whereIn('key', array_keys($grants))->get(['id', 'key', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            DB::table('client_roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique([...$permissions, ...$grants[$role->key]]))),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('violations');
    }
};
