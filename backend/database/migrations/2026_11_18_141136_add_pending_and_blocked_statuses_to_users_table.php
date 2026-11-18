<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY status ENUM('active','suspended','deactivated','pending','blocked') NOT NULL DEFAULT 'active'");
        } else {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_status_index');
                $table->enum('status', ['active', 'suspended', 'deactivated', 'pending', 'blocked'])->default('active')->change();
                $table->index('status');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('users')->whereIn('status', ['pending', 'blocked'])->update(['status' => 'suspended']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY status ENUM('active','suspended','deactivated') NOT NULL DEFAULT 'active'");
        } else {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropIndex('users_status_index');
                $table->enum('status', ['active', 'suspended', 'deactivated'])->default('active')->change();
                $table->index('status');
            });
        }
    }
};
