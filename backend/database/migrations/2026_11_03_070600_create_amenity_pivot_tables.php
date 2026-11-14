<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Building-level amenities (lift, parking...).
        Schema::create('property_amenities', function (Blueprint $table) {
            $table->foreignId('property_id')->constrained('properties')->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained('amenities')->restrictOnDelete();
            $table->primary(['property_id', 'amenity_id']);
            $table->index(['amenity_id', 'property_id']);
        });

        // In-unit amenities (A/C, balcony...).
        Schema::create('unit_amenities', function (Blueprint $table) {
            $table->foreignId('unit_id')->constrained('property_units')->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained('amenities')->restrictOnDelete();
            $table->primary(['unit_id', 'amenity_id']);
            $table->index(['amenity_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_amenities');
        Schema::dropIfExists('property_amenities');
    }
};
