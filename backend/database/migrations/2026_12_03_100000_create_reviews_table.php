<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DATABASE.md §3 / Phase 6.5: reviews. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('rental_id')->constrained('rentals')->restrictOnDelete();
            $table->enum('reviewable_type', ['property', 'user']);
            $table->unsignedBigInteger('reviewable_id');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->enum('status', ['published', 'hidden'])->default('published');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['reviewable_type', 'reviewable_id', 'status']);
            $table->index(['author_id', 'created_at']);
            $table->unique(
                ['author_id', 'rental_id', 'reviewable_type', 'reviewable_id'],
                'reviews_author_rental_subject_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
