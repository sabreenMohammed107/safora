<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PRP groups ↔ client sectors (many to many), edited on admin/haccp/program-sectors.
     */
    public function up(): void
    {
        Schema::create('haccp_program_group_sector', function (Blueprint $table) {
            $table->foreignId('haccp_program_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sector_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['haccp_program_group_id', 'sector_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('haccp_program_group_sector');
    }
};
