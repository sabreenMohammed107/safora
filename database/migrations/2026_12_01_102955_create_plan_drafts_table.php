<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drafts of a new product's HACCP plan, made by the admin assistant from a description or an uploaded workbook
 * (App\Services\Haccp\Drafts). `data` holds the product, stages, hazards and limits, each with where it came
 * from; nothing reaches the reference library until an admin creates the product from the draft.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('plan_drafts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assistant_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 16)->default('draft')->index();
            $table->string('source', 16)->default('chat');
            $table->string('source_file')->nullable();
            $table->string('upload_path')->nullable();
            $table->json('data');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plan_drafts');
    }
};
