<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Stage R D103: properties are no longer approved; only listings are reviewed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropIndex(['approval_status', 'status']);
        });
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approval_reviewed_by');
        });
        Schema::table('properties', function (Blueprint $table): void {
            $table->dropColumn(['approval_status', 'approval_reviewed_at', 'approval_rejection_reason']);
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table): void {
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('approved');
            $table->foreignId('approval_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approval_reviewed_at')->nullable();
            $table->string('approval_rejection_reason', 500)->nullable();
            $table->index(['approval_status', 'status']);
        });
    }
};
