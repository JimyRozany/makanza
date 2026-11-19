<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nearby_places', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 190);
            $table->json('name_translations')->nullable();
            $table->string('category', 50);
            $table->string('address_line', 255)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['category', 'is_active']);
            $table->index(['location_id', 'is_active']);
        });

        Schema::create('property_nearby_places', function (Blueprint $table): void {
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('nearby_place_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedSmallInteger('walking_minutes')->nullable();
            $table->primary(['property_id', 'nearby_place_id']);
            $table->index('nearby_place_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_nearby_places');
        Schema::dropIfExists('nearby_places');
    }
};
