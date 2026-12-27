<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Stage R D93: each room/bed of a per-room/per-bed listing carries its own monthly price. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->decimal('price_amount', 14, 3)->nullable();
        });
        Schema::table('beds', function (Blueprint $table): void {
            $table->decimal('price_amount', 14, 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table): void {
            $table->dropColumn('price_amount');
        });
        Schema::table('beds', function (Blueprint $table): void {
            $table->dropColumn('price_amount');
        });
    }
};
