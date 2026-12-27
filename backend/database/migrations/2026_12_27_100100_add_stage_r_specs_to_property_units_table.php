<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Stage R D101/D110 (2): the hidden 1:1 unit holds the property specs, incl. villa and shop fields. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_units', function (Blueprint $table): void {
            $table->unsignedTinyInteger('floors_count')->nullable();
            $table->decimal('frontage_width_m', 6, 2)->nullable();
            $table->json('utilities')->nullable();
            $table->string('allowed_activity', 150)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_units', function (Blueprint $table): void {
            $table->dropColumn(['floors_count', 'frontage_width_m', 'utilities', 'allowed_activity']);
        });
    }
};
