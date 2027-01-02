<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An encrypted copy of the password of portal users and agents that admins can show, for demo and test
 * sites only: filled while config('safora.show_passwords') is on, otherwise always empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['client_users', 'agents'] as $accounts) {
            Schema::table($accounts, fn (Blueprint $table) => $table->text('readable_password')->nullable()->after('password'));
        }
    }

    public function down(): void
    {
        foreach (['client_users', 'agents'] as $accounts) {
            Schema::table($accounts, fn (Blueprint $table) => $table->dropColumn('readable_password'));
        }
    }
};
