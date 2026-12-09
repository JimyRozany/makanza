<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.3 (#42, #44, Q21/D49): coupons discount a student's `due` commission; one coupon per commission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->foreignId('campaign_id')->nullable()->constrained('campaigns')->restrictOnDelete();
            $table->enum('discount_type', ['fixed', 'percent']);
            $table->decimal('value', 14, 3);
            $table->char('currency_code', 3)->nullable();
            $table->enum('target', ['commission'])->default('commission');
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedSmallInteger('per_user_limit')->nullable();
            $table->unsignedInteger('redemptions_count')->default(0);
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->enum('status', ['active', 'disabled'])->default('active');
            $table->enum('source', ['manual', 'referral'])->default('manual');
            $table->foreignId('issued_to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['status', 'valid_until']);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained('coupons')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('commission_id')->unique()->constrained('commissions')->restrictOnDelete();
            $table->decimal('discount_amount', 14, 3);
            $table->char('currency_code', 3);
            $table->timestamp('created_at')->nullable();
            $table->index(['coupon_id', 'user_id']);
        });

        Schema::table('commissions', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('waive_reason')->constrained('coupons')->restrictOnDelete();
            $table->decimal('discount_amount', 14, 3)->default(0)->after('coupon_id');
        });
    }

    public function down(): void
    {
        Schema::table('commissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn('discount_amount');
        });
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
