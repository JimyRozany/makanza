<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Some auditable models use string primary keys (for example currency
     * codes such as "KWD"), so the identifier column must not be numeric.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->string('auditable_id', 64)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('audit_logs')
            ->whereNotNull('auditable_id')
            ->select(['id', 'auditable_id'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                $ids = $rows
                    ->filter(fn (object $row): bool => ! is_numeric($row->auditable_id))
                    ->pluck('id');

                if ($ids->isNotEmpty()) {
                    DB::table('audit_logs')->whereIn('id', $ids)->update(['auditable_id' => null]);
                }
            });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('auditable_id')->nullable()->change();
        });
    }
};
