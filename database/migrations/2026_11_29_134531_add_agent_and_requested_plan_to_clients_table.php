<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The agent a client belongs to (source "agent"), and the plan and billing cycle asked for at sign-up,
 * which pre-fill the admin's approval form.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->foreignId('requested_plan_id')->nullable()->after('agent_id')->constrained('plans')->nullOnDelete();
            $table->string('requested_cycle', 16)->nullable()->after('requested_plan_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_plan_id');
            $table->dropConstrainedForeignId('agent_id');
            $table->dropColumn('requested_cycle');
        });
    }
};
