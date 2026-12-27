<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage R R8 (D91): coupons discount the subscription price instead of the commission.
 *  - `coupons.target` = `subscription`; `applies_months` = monthly payments discounted by one redemption (1–12).
 *  - `coupon_redemptions` link one discounted subscription request each (`month_number` within the run); rows from
 *    the commission era have no request.
 *  - `subscription_requests` keep the coupon and the discount; `amount` stays the amount to pay.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table): void {
            $table->enum('target', ['commission', 'subscription'])->default('subscription')->change();
        });
        DB::table('coupons')->update(['target' => 'subscription']);
        Schema::table('coupons', function (Blueprint $table): void {
            $table->enum('target', ['subscription'])->default('subscription')->change();
            $table->unsignedTinyInteger('applies_months')->default(1);
        });

        Schema::table('subscription_requests', function (Blueprint $table): void {
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->restrictOnDelete();
            $table->decimal('discount_amount', 14, 3)->default(0);
        });

        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->foreignId('subscription_request_id')->nullable()->unique()->constrained('subscription_requests')->restrictOnDelete();
            $table->unsignedTinyInteger('month_number')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->dropForeign(['subscription_request_id']);
        });
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->dropUnique(['subscription_request_id']);
        });
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->dropColumn(['subscription_request_id', 'month_number']);
        });
        Schema::table('subscription_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coupon_id');
        });
        Schema::table('subscription_requests', function (Blueprint $table): void {
            $table->dropColumn('discount_amount');
        });
        Schema::table('coupons', function (Blueprint $table): void {
            $table->dropColumn('applies_months');
            $table->enum('target', ['commission', 'subscription'])->default('commission')->change();
        });
        DB::table('coupons')->update(['target' => 'commission']);
        Schema::table('coupons', function (Blueprint $table): void {
            $table->enum('target', ['commission'])->default('commission')->change();
        });
    }
};
