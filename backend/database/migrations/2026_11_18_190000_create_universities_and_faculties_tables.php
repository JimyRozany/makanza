<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('universities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 190);
            $table->json('name_translations')->nullable();
            $table->string('slug', 190)->unique();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['location_id', 'is_active']);
        });

        Schema::create('faculties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('university_id')->constrained()->restrictOnDelete();
            $table->string('name', 190);
            $table->json('name_translations')->nullable();
            $table->string('slug', 190);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['university_id', 'slug']);
            $table->index(['university_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faculties');
        Schema::dropIfExists('universities');
    }
};
