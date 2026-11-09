<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A branch's HACCP team (Codex CXC 1-1969 step 1): each member optionally linked to a portal account
     * of the company, with their team role (one leader per branch), qualification, responsibilities, a
     * backup member and when their HACCP training expires.
     */
    public function up(): void
    {
        Schema::create('haccp_team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('client_user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('role', 24);
            $table->string('job_title', 120)->nullable();
            $table->string('qualification', 255)->nullable();
            $table->text('responsibilities')->nullable();
            $table->foreignId('backup_member_id')->nullable()->constrained('haccp_team_members')->nullOnDelete();
            $table->string('evidence', 255)->nullable();
            $table->date('appointed_on')->nullable();
            $table->date('training_expires_on')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'role']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('haccp_team_members');
    }
};
