<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An English version of an employee's name and job title (HasEnglishText), so the English interface shows
 * no Arabic data. Left empty, the typed value is shown; `safora:english:fill` fills what is missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('name_en', 150)->nullable()->after('name');
            $table->string('job_title_en', 120)->nullable()->after('job_title');
        });
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(['name_en', 'job_title_en']));
    }
};
