<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Flow diagram details (Codex steps 4–5): what enters and leaves each step, rework loops back to an
     * earlier step, and the on-site verification of the whole flow. Any change to the steps clears the
     * verification; each verification raises the flow's version.
     */
    public function up(): void
    {
        Schema::table('process_steps', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            $table->string('inputs', 1000)->nullable()->after('description');
            $table->string('outputs', 1000)->nullable()->after('inputs');
            $table->foreignId('rework_to_step_id')->nullable()->after('outputs')->constrained('process_steps')->nullOnDelete();
        });

        Schema::table('process_flows', function (Blueprint $table) {
            $table->unsignedSmallInteger('version')->default(0)->after('product_id');
            $table->timestamp('verified_at')->nullable()->after('version');
            $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('client_users')->nullOnDelete();
            $table->string('verification_note', 500)->nullable()->after('verified_by');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('process_flows', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn(['version', 'verified_at', 'verification_note']);
        });

        Schema::table('process_steps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rework_to_step_id');
            $table->dropColumn(['description', 'inputs', 'outputs']);
        });
    }
};
