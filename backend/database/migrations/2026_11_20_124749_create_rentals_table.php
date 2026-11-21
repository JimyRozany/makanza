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
        Schema::create('rentals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('rental_listing_id')->constrained('rental_listings')->restrictOnDelete();
            $table->foreignId('unit_id')->constrained('property_units')->restrictOnDelete();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->enum('rentable_type', ['unit', 'room', 'bed']);
            $table->unsignedBigInteger('rentable_id');
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedTinyInteger('occupants_count')->default(1);
            $table->decimal('price_amount', 14, 3);
            $table->char('currency_code', 3);
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->enum('rental_period', ['daily', 'weekly', 'monthly', 'yearly']);
            $table->decimal('deposit_amount', 14, 3)->nullable();
            $table->enum('status', ['upcoming', 'active', 'ended', 'cancelled'])->default('upcoming');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason_code', 30)->nullable();
            $table->string('cancellation_note', 500)->nullable();
            $table->unsignedBigInteger('active_unit_id')->nullable()
                ->storedAs("CASE WHEN status IN ('upcoming','active') AND rentable_type = 'unit' THEN rentable_id ELSE NULL END");
            $table->unsignedBigInteger('active_room_id')->nullable()
                ->storedAs("CASE WHEN status IN ('upcoming','active') AND rentable_type = 'room' THEN rentable_id ELSE NULL END");
            $table->unsignedBigInteger('active_bed_id')->nullable()
                ->storedAs("CASE WHEN status IN ('upcoming','active') AND rentable_type = 'bed' THEN rentable_id ELSE NULL END");
            $table->timestamps();

            $table->unique('active_unit_id');
            $table->unique('active_room_id');
            $table->unique('active_bed_id');
            $table->index(['student_id', 'status']);
            $table->index(['owner_id', 'status']);
            $table->index(['property_id', 'status']);
            $table->index(['status', 'start_date']);
            $table->index(['status', 'end_date']);
            $table->index(['rentable_type', 'rentable_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rentals');
    }
};
