<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.4 (#43, D49/D84): one referral code per user; a user can be referred once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('code', 20)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('referral_code_id')->constrained('referral_codes')->restrictOnDelete();
            $table->enum('status', ['pending', 'qualified', 'rewarded', 'rejected'])->default('pending');
            $table->timestamp('qualified_at')->nullable();
            $table->foreignId('qualifying_rental_id')->nullable()->constrained('rentals')->restrictOnDelete();
            $table->foreignId('reward_coupon_id')->nullable()->constrained('coupons')->restrictOnDelete();
            $table->string('rejection_reason', 100)->nullable();
            $table->timestamps();
            $table->index(['referrer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_codes');
    }
};
