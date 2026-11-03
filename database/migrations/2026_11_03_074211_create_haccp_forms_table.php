<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * HACCP forms (Sprint 4, 04_DATA_MODEL.md §2): one row per form template, its structure in
     * `config` (shape depends on `layout_type`). Deleting soft-deletes, so codes are never reused
     * and client records keep pointing at their form.
     */
    public function up(): void
    {
        Schema::create('haccp_forms', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('eib_code', 16)->nullable()->index();
            $table->foreignId('program_id')->constrained('haccp_programs')->cascadeOnDelete();
            $table->json('title');
            $table->json('frequency')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->string('layout_type', 32)->index();
            $table->json('config');
            $table->string('map_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['program_id', 'sort_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('haccp_forms');
    }
};
