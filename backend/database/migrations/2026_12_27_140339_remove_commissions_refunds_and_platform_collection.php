<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage R D89: no commission and no money collected by the platform. Drops commissions, refunds,
 * `coupon_redemptions.commission_id` (R8 links redemptions to subscriptions) and `rent_payments.collected_via_platform`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->dropForeign(['commission_id']);
        });
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->dropUnique(['commission_id']);
        });
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            $table->dropColumn('commission_id');
        });
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('commissions');
        Schema::table('rent_payments', function (Blueprint $table): void {
            $table->dropIndex(['collected_via_platform', 'status']);
        });
        Schema::table('rent_payments', function (Blueprint $table): void {
            $table->dropColumn('collected_via_platform');
        });
    }

    public function down(): void
    {
        Schema::table('rent_payments', function (Blueprint $table): void {
            $table->boolean('collected_via_platform')->default(false);
            $table->index(['collected_via_platform', 'status']);
        });
        Schema::create('commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rental_id')->constrained('rentals')->restrictOnDelete();
            $table->enum('payer_type', ['student', 'owner']);
            $table->foreignId('payer_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 14, 3);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->enum('status', ['due', 'collected', 'waived'])->default('due');
            $table->json('calculation');
            $table->date('due_date')->nullable();
            $table->timestamp('collected_at')->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('collection_note', 500)->nullable();
            $table->timestamp('waived_at')->nullable();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('waive_reason', 500)->nullable();
            $table->foreignId('coupon_id')->nullable()->constrained('coupons')->restrictOnDelete();
            $table->decimal('discount_amount', 14, 3)->default(0);
            $table->timestamps();

            $table->unique(['rental_id', 'payer_type']);
            $table->index(['status', 'due_date']);
            $table->index(['payer_id', 'status']);
            $table->index(['created_at', 'id']);
        });
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rent_payment_id')->constrained('rent_payments')->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 14, 3);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('reason', 500);
            $table->enum('status', ['requested', 'approved', 'rejected', 'processed'])->default('requested');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->string('processing_reference', 100)->nullable();
            $table->timestamps();

            $table->index(['rent_payment_id', 'status']);
            $table->index(['status', 'created_at']);
        });
        Schema::table('coupon_redemptions', function (Blueprint $table): void {
            // Old redemptions have no commission left to point to, so the restored column is nullable.
            $table->foreignId('commission_id')->nullable()->unique()->constrained('commissions')->restrictOnDelete();
        });
    }
};
