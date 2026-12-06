<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DATABASE.md #34: support cases, public/internal messages and private attachments. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_cases', function (Blueprint $table): void {
            $table->id();
            $table->enum('type', ['ticket', 'complaint', 'dispute']);
            $table->string('reference', 20)->unique();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('against_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('rental_id')->nullable()->constrained('rentals')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('property_id')->nullable()->constrained('properties')->restrictOnDelete();
            $table->string('category', 30)->nullable();
            $table->string('subject', 190);
            $table->text('description');
            $table->enum('status', ['open', 'in_progress', 'resolved', 'closed'])->default('open');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['type', 'status', 'created_at']);
            $table->index(['assigned_to', 'status']);
            $table->index('opened_by');
            $table->index('against_user_id');
            $table->index('rental_id');
        });

        Schema::create('support_case_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_case_id')->constrained('support_cases')->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['support_case_id', 'id']);
        });

        Schema::create('support_case_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_case_id')->constrained('support_cases')->restrictOnDelete();
            $table->foreignId('support_case_message_id')->nullable()->constrained('support_case_messages')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('original_name', 190);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['support_case_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_case_attachments');
        Schema::dropIfExists('support_case_messages');
        Schema::dropIfExists('support_cases');
    }
};
