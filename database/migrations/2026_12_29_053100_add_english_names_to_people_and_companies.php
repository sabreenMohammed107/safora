<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The English version of names and short texts people type in one language (companies, branches, cities, people,
 * staff roles). The original column keeps what was typed; `{column}_en` is shown in the English interface when
 * it is filled (HasEnglishText), typed in the forms or filled by EnglishFiller.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const array COLUMNS = [
        'clients' => ['company', 'contact_name'],
        'client_branches' => ['name', 'city', 'address', 'manager'],
        'client_users' => ['name'],
        'admins' => ['name', 'title'],
        'agents' => ['name', 'city'],
        'admin_roles' => ['name', 'description'],
        'client_roles' => ['name', 'description'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                foreach ($columns as $column) {
                    $blueprint->string($column.'_en')->nullable()->after($column);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                $blueprint->dropColumn(array_map(fn (string $column): string => $column.'_en', $columns));
            });
        }
    }
};
