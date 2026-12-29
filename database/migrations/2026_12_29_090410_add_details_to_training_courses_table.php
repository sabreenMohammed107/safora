<?php

declare(strict_types=1);

use Database\Seeders\TrainingCourseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Course cards (portal «الدورات», admin library): a short description, the topics taught (one per
     * line, both translatable), the course length in hours and a cover (icon + colour). SAFORA's
     * starter courses get theirs filled in.
     */
    public function up(): void
    {
        Schema::table('training_courses', function (Blueprint $table) {
            $table->json('description')->nullable()->after('name');
            $table->json('topics')->nullable()->after('description');
            $table->unsignedSmallInteger('hours')->nullable()->after('validity_months');
            $table->string('icon', 48)->nullable()->after('hours');
            $table->string('color', 16)->nullable()->after('icon');
        });

        TrainingCourseSeeder::fillDetails();
    }

    public function down(): void
    {
        Schema::table('training_courses', function (Blueprint $table) {
            $table->dropColumn(['description', 'topics', 'hours', 'icon', 'color']);
        });
    }
};
