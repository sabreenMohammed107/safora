<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * PRP groups ↔ client sectors (sector_categories: hospitals, restaurants…), edited on
     * admin/haccp/program-sectors. The matrix used to link the food sectors by mistake: a client sector
     * takes over every group that was linked to one of the food sectors it grants. The old table
     * (haccp_program_group_sector) is no longer read and is left as it is.
     */
    public function up(): void
    {
        Schema::create('haccp_program_group_category', function (Blueprint $table) {
            $table->foreignId('haccp_program_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sector_category_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['haccp_program_group_id', 'sector_category_id']);
        });

        $now = now();

        $links = DB::table('haccp_program_group_sector as linked')
            ->join('sector_category_sector as granted', 'granted.sector_id', '=', 'linked.sector_id')
            ->distinct()
            ->get(['linked.haccp_program_group_id', 'granted.sector_category_id'])
            ->map(fn (object $link): array => [...(array) $link, 'created_at' => $now, 'updated_at' => $now])
            ->all();

        DB::table('haccp_program_group_category')->insert($links);
    }

    public function down(): void
    {
        Schema::dropIfExists('haccp_program_group_category');
    }
};
