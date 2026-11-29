<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales agents: created by SAFORA admins, sign in at /agent (guard "agent"), bring in clients through their
 * referral link or by adding them, and manage those clients' branches and users. Approval stays with admins.
 * Agents are deactivated, never deleted, so their clients stay attributable.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->nullable()->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 32)->nullable();
            $table->string('city')->nullable();
            $table->string('referral_code', 32)->unique();
            $table->text('notes')->nullable();
            $table->string('password');
            $table->boolean('must_change_password')->default(false);
            $table->string('locale', 2)->default('ar');
            $table->boolean('active')->default(true);
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};
