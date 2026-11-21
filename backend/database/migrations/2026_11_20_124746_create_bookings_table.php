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
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            // RESTRICT on both base columns of the active-booking generated columns (MySQL 1215).
            $table->foreignId('rental_listing_id')->constrained('rental_listings')->restrictOnDelete();
            $table->foreignId('tenant_id')->constrained('users')->restrictOnDelete();
            $table->enum('rentable_type', ['unit', 'room', 'bed']);
            $table->unsignedBigInteger('rentable_id');
            $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled', 'completed'])->default('pending');
            $table->text('message')->nullable();
            $table->date('desired_move_in')->nullable();
            $table->unsignedTinyInteger('occupants')->nullable();
            $table->unsignedSmallInteger('stay_length_periods')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('responded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('responded_at')->nullable();
            $table->string('response_note', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason_code', 30)->nullable();
            $table->string('cancel_note', 500)->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedBigInteger('active_listing_id')->nullable()
                ->storedAs("CASE WHEN status IN ('pending','accepted') THEN rental_listing_id ELSE NULL END");
            $table->unsignedBigInteger('active_tenant_id')->nullable()
                ->storedAs("CASE WHEN status IN ('pending','accepted') THEN tenant_id ELSE NULL END");
            $table->timestamps();

            $table->unique(['active_listing_id', 'active_tenant_id']);
            $table->index(['rental_listing_id', 'status']);
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['rentable_type', 'rentable_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
