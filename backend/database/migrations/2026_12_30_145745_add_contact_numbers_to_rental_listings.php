<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D111: each listing carries its own phone and WhatsApp numbers. They are shown to a seeker only after the owner
 * accepts their viewing or booking request; empty numbers fall back to the advertiser's profile phone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rental_listings', function (Blueprint $table) {
            $table->string('contact_phone', 32)->nullable()->after('description');
            $table->string('contact_whatsapp', 32)->nullable()->after('contact_phone');
        });
    }

    public function down(): void
    {
        Schema::table('rental_listings', function (Blueprint $table) {
            $table->dropColumn(['contact_phone', 'contact_whatsapp']);
        });
    }
};
