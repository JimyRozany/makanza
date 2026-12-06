<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DATABASE.md #35 (3/4): notification_deliveries (unique per broadcast/user/channel = idempotent resend). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_broadcast_id')->nullable()->constrained('notification_broadcasts')->nullOnDelete();
            $table->char('notification_id', 36)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('channel', ['database', 'email', 'push']);
            $table->enum('status', ['queued', 'sent', 'failed', 'skipped'])->default('queued');
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['notification_broadcast_id', 'user_id', 'channel'], 'notification_deliveries_unique');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
