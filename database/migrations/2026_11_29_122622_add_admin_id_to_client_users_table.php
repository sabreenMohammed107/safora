<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A SAFORA admin's own (hidden) portal account inside a client company, used when the admin opens
 * that company's portal. Everything done there is attributed to the admin, never to a company user.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('client_users', function (Blueprint $table) {
            $table->foreignId('admin_id')->nullable()->after('client_role_id')->constrained('admins')->nullOnDelete();
            $table->unique(['client_id', 'admin_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_users', function (Blueprint $table) {
            $table->dropUnique(['client_id', 'admin_id']);
            $table->dropConstrainedForeignId('admin_id');
        });
    }
};
