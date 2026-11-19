<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('university_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('faculty_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('student_number', 50)->nullable();
            $table->unsignedTinyInteger('year_of_study')->nullable();
            $table->enum('verification_status', ['unverified', 'pending', 'verified', 'rejected'])->default('unverified');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['university_id', 'student_number']);
            $table->index('verification_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_profiles');
    }
};
