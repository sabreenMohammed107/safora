<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An agent may have a team: members are agent logins whose `parent_id` points at the main agent account
 * (the agency). Clients stay linked to the main account; members work on all of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('agents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};
