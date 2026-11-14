<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Clean up a table left behind by an earlier failed run (MySQL DDL is not transactional).
        Schema::dropIfExists('property_images');

        Schema::create('property_images', function (Blueprint $table) {
            $table->id();
            // RESTRICT, not CASCADE: MySQL forbids ON DELETE CASCADE on the base column of a stored
            // generated column (cover_property_id below, error 1215). Properties are archived,
            // never hard-deleted, so nothing is lost; it also avoids orphaned files in storage.
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('property_units')->nullOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('disk', 30);
            $table->string('path', 255);
            $table->string('original_name', 190)->nullable();
            $table->string('mime_type', 50);
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('alt_text', 190)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_cover')->default(false);
            // At most one cover per property, enforced by the database. CASE WHEN (not IF())
            // keeps the expression valid on both MySQL and SQLite.
            $table->unsignedBigInteger('cover_property_id')->nullable()
                ->storedAs('CASE WHEN is_cover = 1 THEN property_id ELSE NULL END')
                ->unique();
            $table->timestamps();

            $table->index(['property_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_images');
    }
};
