<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sales agent's own (hidden) portal account inside one of the agent's client companies, used when the
 * agent opens that company's portal. Everything done there is attributed to the agent. Deleted with the
 * agent so it can never turn into an ordinary company user.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('client_users', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('admin_id')->constrained('agents')->cascadeOnDelete();
            $table->unique(['client_id', 'agent_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_users', function (Blueprint $table) {
            $table->dropUnique(['client_id', 'agent_id']);
            $table->dropConstrainedForeignId('agent_id');
        });
    }
};
