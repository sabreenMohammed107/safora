<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Branch-level HACCP data (Sprint 8, 04_DATA_MODEL.md): client requests (a product asked for by one
     * branch), the branch's links to the HACCP libraries (plans, control points, critical limits,
     * traceability) and the marks that a plan section was filled from its template once. Module records
     * (plan sections, monitoring, readings, trace tabs) live in haccp_records with module / ref_id /
     * section instead of a form. Products approved from a request may be private to the requesting client.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('sector_id')->constrained()->cascadeOnDelete();
        });

        Schema::table('haccp_plan_templates', function (Blueprint $table) {
            $table->json('sectors')->nullable()->after('icon');
        });

        Schema::table('haccp_trace_templates', function (Blueprint $table) {
            $table->string('sector', 64)->nullable()->after('code')->index();
        });

        Schema::create('client_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('client_branches')->nullOnDelete();
            $table->string('type', 16);
            $table->json('payload');
            $table->string('status', 16)->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index(['client_id', 'status']);
        });

        Schema::create('haccp_branch_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->string('type', 16);
            $table->unsignedBigInteger('ref_id');
            $table->foreignId('linked_by')->nullable()->constrained('client_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'type', 'ref_id']);
        });

        Schema::create('haccp_seed_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('client_branches')->cascadeOnDelete();
            $table->string('module', 16);
            $table->unsignedBigInteger('ref_id');
            $table->string('section', 24);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['branch_id', 'module', 'ref_id', 'section']);
        });

        Schema::table('haccp_records', function (Blueprint $table) {
            $table->foreignId('form_id')->nullable()->change();
            $table->string('form_code', 24)->nullable()->change();
            $table->string('module', 16)->nullable()->after('branch_id');
            $table->unsignedBigInteger('ref_id')->nullable()->after('module');
            $table->string('section', 24)->nullable()->after('ref_id');

            $table->index(['branch_id', 'module', 'ref_id', 'section']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('haccp_records', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'module', 'ref_id', 'section']);
            $table->dropColumn(['module', 'ref_id', 'section']);
        });

        Schema::dropIfExists('haccp_seed_marks');
        Schema::dropIfExists('haccp_branch_links');
        Schema::dropIfExists('client_requests');

        Schema::table('haccp_trace_templates', function (Blueprint $table) {
            $table->dropIndex(['sector']);
            $table->dropColumn('sector');
        });

        Schema::table('haccp_plan_templates', function (Blueprint $table) {
            $table->dropColumn('sectors');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
        });
    }
};
