<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The relational hazard library (HZ-B-001…), replacing the JSON register in haccp_plan_refs (key
     * `hazards`). `group` holds a HazardGroup value; name and sub_type are translatable JSON. Rows are
     * soft-deleted so branch hazard analyses keep showing the hazard they were filled with.
     */
    public function up(): void
    {
        Schema::create('hazards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('group', 16)->index();
            $table->json('sub_type')->nullable();
            $table->json('name');
            $table->string('source', 500)->nullable();
            $table->unsignedTinyInteger('typical_severity')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hazards');
    }
};
