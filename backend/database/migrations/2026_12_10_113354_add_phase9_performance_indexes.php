<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9 index review (EXPLAIN): admin lists sort the whole table by these columns
 * when no filter is set, and the admin dashboard counts properties by status alone.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private array $indexes = [
        'properties' => ['status'],
        'rentals' => ['start_date', 'id'],
        'rent_payments' => ['due_date', 'id'],
        'bookings' => ['created_at', 'id'],
        'commissions' => ['created_at', 'id'],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                $blueprint->index($columns);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns): void {
                $blueprint->dropIndex($columns);
            });
        }
    }
};
