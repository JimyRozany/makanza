<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('rental_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained('property_units')->restrictOnDelete();
            $table->enum('rentable_type', ['unit', 'room', 'bed']);
            $table->unsignedBigInteger('rentable_id');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title', 190);
            $table->string('slug', 220)->unique();
            $table->text('description')->nullable();
            $table->decimal('price_amount', 14, 3);
            $table->char('currency_code', 3);
            $table->enum('rental_period', ['daily', 'weekly', 'monthly', 'yearly']);
            $table->decimal('deposit_amount', 14, 3)->nullable();
            $table->date('available_from')->nullable();
            $table->date('available_until')->nullable();
            $table->enum('status', ['draft', 'pending_review', 'published', 'rejected', 'paused', 'archived'])->default('draft');
            $table->unsignedBigInteger('active_unit_id')->nullable()->storedAs("CASE WHEN status IN ('draft','pending_review','published','paused') AND rentable_type = 'unit' THEN rentable_id ELSE NULL END")->unique();
            $table->unsignedBigInteger('active_room_id')->nullable()->storedAs("CASE WHEN status IN ('draft','pending_review','published','paused') AND rentable_type = 'room' THEN rentable_id ELSE NULL END")->unique();
            $table->unsignedBigInteger('active_bed_id')->nullable()->storedAs("CASE WHEN status IN ('draft','pending_review','published','paused') AND rentable_type = 'bed' THEN rentable_id ELSE NULL END")->unique();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->index(['status', 'published_at']);
            $table->index(['status', 'rental_period', 'price_amount']);
            $table->index('unit_id');
            $table->index('currency_code');
            $table->index(['rentable_type', 'rentable_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rental_listings');
    }
};
