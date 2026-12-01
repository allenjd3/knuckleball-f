<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Knuckleball Pro entitlement + mobile columns. Cashier's existing `stripe_id`
 * column is reused as the Stripe customer id rather than adding a duplicate
 * `stripe_customer_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('pro_expires_at')->nullable()->index();
            $table->string('pro_entitlement_source')->nullable();
            $table->string('revenuecat_app_user_id')->nullable()->unique();
            $table->string('expo_push_token')->nullable();
            $table->unsignedInteger('monthly_scan_count')->default(0);
            $table->timestamp('scan_count_reset_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['revenuecat_app_user_id']);
            $table->dropIndex(['pro_expires_at']);
            $table->dropColumn([
                'pro_expires_at',
                'pro_entitlement_source',
                'revenuecat_app_user_id',
                'expo_push_token',
                'monthly_scan_count',
                'scan_count_reset_at',
            ]);
        });
    }
};
