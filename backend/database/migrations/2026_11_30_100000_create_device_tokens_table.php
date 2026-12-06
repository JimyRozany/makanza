<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DATABASE.md #36: device_tokens (API contract for the separately built mobile app). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('platform', ['ios', 'android', 'web']);
            $table->text('token'); // encrypted cast
            $table->char('token_hash', 64)->unique(); // sha256 of the plain token (lookup + idempotency)
            $table->string('device_name', 100)->nullable();
            $table->string('app_version', 30)->nullable();
            $table->string('locale', 5)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_tokens');
    }
};
