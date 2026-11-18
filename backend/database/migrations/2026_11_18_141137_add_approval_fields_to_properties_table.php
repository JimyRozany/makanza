<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->enum('approval_status', ['pending', 'approved', 'rejected'])->default('approved');
            $table->foreignId('approval_reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approval_reviewed_at')->nullable();
            $table->string('approval_rejection_reason', 500)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('featured_at')->nullable();
            $table->index(['approval_status', 'status']);
            $table->index('is_featured');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropForeign(['approval_reviewed_by']);
            $table->dropIndex(['approval_status', 'status']);
            $table->dropIndex(['is_featured']);
            $table->dropColumn([
                'approval_status', 'approval_reviewed_by', 'approval_reviewed_at',
                'approval_rejection_reason', 'is_featured', 'featured_at',
            ]);
        });
    }
};
