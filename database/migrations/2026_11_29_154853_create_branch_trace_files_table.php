<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A branch's own traceability & recall file for one of its products (11_ClientCenter "التتبع والاستدعاء").
 * The branch reads SAFORA's file (product_trace_files, else the template) until its first save copies it
 * here; deleting the row restores SAFORA's file.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('branch_trace_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->json('records');
            $table->foreignId('updated_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('branch_trace_files');
    }
};
