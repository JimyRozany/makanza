<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stage R R7 (D96, D97):
 *  - `listing_view_visits` dedupes one view per visitor per listing per day; `visitor_key` is an HMAC of the user
 *    id or of a random first-party visitor id — never an IP. Rows are only needed for the current day.
 *  - `listing_daily_stats` keeps the daily view counts; `listing-views:prune` deletes days older than
 *    `retention.listing_views_days` (default 365, in line with D78).
 *  - `support_cases.priority` is set from the opener's plan when the case is opened.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_view_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('rental_listings')->cascadeOnDelete();
            $table->char('visitor_key', 64);
            $table->date('view_date');
            $table->timestamp('created_at')->nullable();
            $table->unique(['listing_id', 'visitor_key', 'view_date']);
            $table->index('view_date');
        });

        Schema::create('listing_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('rental_listings')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unique(['listing_id', 'date']);
            $table->index('date');
        });

        Schema::table('support_cases', function (Blueprint $table) {
            $table->enum('priority', ['normal', 'priority', 'premium'])->default('normal');
            $table->index(['priority', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('support_cases', function (Blueprint $table) {
            $table->dropIndex(['priority', 'created_at']);
            $table->dropColumn('priority');
        });
        Schema::dropIfExists('listing_daily_stats');
        Schema::dropIfExists('listing_view_visits');
    }
};
