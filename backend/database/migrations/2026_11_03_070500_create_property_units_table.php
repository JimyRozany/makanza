<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedTinyInteger('bedrooms')->default(0);
            $table->decimal('bathrooms', 3, 1)->default(1.0);
            $table->decimal('area_sqm', 8, 2)->nullable();
            $table->smallInteger('floor')->nullable();
            $table->enum('furnishing', ['unfurnished', 'partially_furnished', 'furnished'])->nullable();
            $table->unsignedTinyInteger('max_occupants')->nullable();
            $table->text('description')->nullable();
            $table->enum('status', ['active', 'archived'])->default('active');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['property_id', 'name']);
            $table->index(['property_id', 'status']);
            $table->index('bedrooms');
            $table->index('bathrooms');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_units');
    }
};
