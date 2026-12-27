<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage R R6 (D94, D95): featured placement moves from the property to the listing; plan credits are recorded in
 * `listing_feature_uses`; `priority_tier` is copied from the advertiser's plan for the default search order.
 * Development data is fake (D100): property placements are not carried over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_listings', function (Blueprint $table) {
            $table->timestamp('featured_at')->nullable();
            $table->timestamp('featured_until')->nullable();
            $table->enum('featured_source', ['credit', 'admin', 'campaign'])->nullable();
            $table->foreignId('featured_campaign_id')->nullable()->constrained('campaigns')->restrictOnDelete();
            $table->unsignedTinyInteger('priority_tier')->default(0);
            $table->index(['status', 'priority_tier', 'published_at']);
            $table->index(['featured_at', 'featured_until']);
        });

        Schema::create('listing_feature_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->foreignId('listing_id')->constrained('rental_listings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamps();
            $table->index(['subscription_id', 'created_at']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('featured_campaign_id');
        });
        Schema::table('properties', function (Blueprint $table) {
            $table->dropIndex(['is_featured']);
        });
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn(['is_featured', 'featured_at', 'featured_until']);
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false);
            $table->timestamp('featured_at')->nullable();
            $table->timestamp('featured_until')->nullable();
            $table->foreignId('featured_campaign_id')->nullable()->constrained('campaigns')->restrictOnDelete();
            $table->index('is_featured');
        });

        Schema::dropIfExists('listing_feature_uses');

        Schema::table('rental_listings', function (Blueprint $table) {
            $table->dropIndex(['status', 'priority_tier', 'published_at']);
            $table->dropIndex(['featured_at', 'featured_until']);
            $table->dropConstrainedForeignId('featured_campaign_id');
            $table->dropColumn(['featured_at', 'featured_until', 'featured_source', 'priority_tier']);
        });
    }
};
