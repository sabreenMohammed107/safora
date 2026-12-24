<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A branch's own copy of a product's HACCP plan document («بيانات الخطة», 11_ClientCenter): the document
 * control, product description, raw materials and the site tables (HACCP team, PRP matrix, verification)
 * completed with the facility's own data. Saved on the branch's first change; deleting it restores SAFORA's.
 * `base_signature` is SAFORA's document at copy time, to tell the branch when SAFORA updated it since.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('branch_plan_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->json('data');
            $table->string('base_signature', 40)->nullable();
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
        Schema::dropIfExists('branch_plan_documents');
    }
};
