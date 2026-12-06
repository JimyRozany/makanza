<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** DATABASE.md #18c: abuse_reports. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abuse_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('reportable_type', ['listing', 'property', 'review', 'user']);
            $table->unsignedBigInteger('reportable_id');
            $table->enum('reason', ['spam', 'fraud', 'inaccurate', 'inappropriate', 'other']);
            $table->text('details')->nullable();
            $table->enum('status', ['open', 'reviewing', 'resolved', 'dismissed'])->default('open');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->char('open_key', 64)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['reportable_type', 'reportable_id']);
            $table->unique('open_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abuse_reports');
    }
};
