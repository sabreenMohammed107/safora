<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A subscription opens the portal only once it is paid. Subscriptions that existed before
     * payments were tracked count as paid, so no running client is locked out.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('end_date');
            $table->string('payment_method', 20)->nullable()->after('paid_at');
            $table->decimal('paid_amount', 12, 2)->nullable()->after('payment_method');
            $table->string('payment_reference', 64)->nullable()->after('paid_amount');
        });

        DB::table('subscriptions')->whereNull('paid_at')->update([
            'paid_at' => DB::raw('created_at'),
            'payment_method' => 'legacy',
        ]);
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'payment_method', 'paid_amount', 'payment_reference']);
        });
    }
};
