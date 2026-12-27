<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage R R5 (D90, D92, D98): plans, subscription requests (manual payment, admin approval) and subscriptions.
 *  - Free is the default plan and has no subscription row.
 *  - one open (active/grace) subscription and one pending request per user: generated unique columns
 *  - `rental_listings.plan_paused_at` marks listings paused because the plan limit went down; they come back on renewal
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name_en', 100);
            $table->string('name_ar', 100);
            $table->decimal('price_amount', 14, 3);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->unsignedSmallInteger('listings_limit');
            $table->unsignedSmallInteger('featured_credits')->default(0);
            $table->unsignedTinyInteger('priority_tier')->default(0);
            $table->enum('stats_level', ['none', 'basic', 'detailed', 'advanced'])->default('none');
            $table->enum('support_level', ['normal', 'priority', 'premium'])->default('normal');
            $table->unsignedSmallInteger('listing_duration_days')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['is_active', 'sort_order']);
        });

        Schema::create('subscription_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->enum('kind', ['new', 'renewal', 'upgrade', 'downgrade']);
            $table->decimal('amount', 14, 3);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->string('payment_method', 50);
            $table->string('payment_reference', 100);
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('original_name', 190);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'reviewed_at']);
        });
        Schema::table('subscription_requests', function (Blueprint $table): void {
            $expression = "CASE WHEN status = 'pending' THEN user_id ELSE NULL END";
            $column = $table->unsignedBigInteger('pending_user_id')->nullable();
            DB::getDriverName() === 'sqlite' ? $column->virtualAs($expression) : $column->storedAs($expression);
        });
        Schema::table('subscription_requests', function (Blueprint $table): void {
            $table->unique('pending_user_id');
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->enum('status', ['active', 'grace', 'ended'])->default('active');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('grace_ends_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('next_plan_id')->nullable()->constrained('plans')->restrictOnDelete();
            $table->foreignId('keep_listing_id')->nullable()->constrained('rental_listings')->nullOnDelete();
            $table->foreignId('activated_by_request_id')->nullable()->constrained('subscription_requests')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'ends_at']);
            $table->index(['status', 'grace_ends_at']);
            $table->index(['user_id', 'status']);
        });
        Schema::table('subscriptions', function (Blueprint $table): void {
            $expression = "CASE WHEN status IN ('active', 'grace') THEN user_id ELSE NULL END";
            $column = $table->unsignedBigInteger('open_user_id')->nullable();
            DB::getDriverName() === 'sqlite' ? $column->virtualAs($expression) : $column->storedAs($expression);
        });
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->unique('open_user_id');
        });
        Schema::table('subscription_requests', function (Blueprint $table): void {
            $table->foreign('subscription_id')->references('id')->on('subscriptions')->nullOnDelete();
        });

        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->timestamp('plan_paused_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropColumn('plan_paused_at');
        });
        // subscriptions and subscription_requests reference each other.
        Schema::withoutForeignKeyConstraints(function (): void {
            Schema::dropIfExists('subscriptions');
            Schema::dropIfExists('subscription_requests');
        });
        Schema::dropIfExists('plans');
    }
};
