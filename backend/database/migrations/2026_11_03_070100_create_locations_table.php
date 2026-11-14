<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->enum('type', ['country', 'region', 'city', 'district', 'neighborhood']);
            $table->string('name', 150);
            $table->json('name_translations')->nullable();
            $table->string('slug', 190);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // NOTE: MySQL allows several NULL parent_id rows, so uniqueness of root slugs
            // is enforced in the Form Request as well.
            $table->unique(['parent_id', 'slug']);
            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
