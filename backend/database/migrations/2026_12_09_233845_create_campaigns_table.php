<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8.2 (#41, #44, D49): campaigns and scheduled featured placement on properties.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->enum('type', ['discount', 'featured', 'announcement']);
            $table->enum('status', ['draft', 'scheduled', 'active', 'ended', 'cancelled'])->default('draft');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::table('properties', function (Blueprint $table) {
            $table->timestamp('featured_until')->nullable()->after('featured_at');
            $table->foreignId('featured_campaign_id')->nullable()->after('featured_until')->constrained('campaigns')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropConstrainedForeignId('featured_campaign_id');
            $table->dropColumn('featured_until');
        });
        Schema::dropIfExists('campaigns');
    }
};
