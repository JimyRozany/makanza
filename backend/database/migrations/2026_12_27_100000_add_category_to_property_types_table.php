<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Stage R D101/D102: property type category and whether rooms/beds may be rented separately. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_types', function (Blueprint $table): void {
            $table->enum('category', ['residential', 'commercial'])->default('residential')->after('name_translations');
            $table->boolean('allows_room_rental')->default(false)->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('property_types', function (Blueprint $table): void {
            $table->dropColumn(['category', 'allows_room_rental']);
        });
    }
};
