<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stage R D93/D101/D102/D103: a listing is the offer (sale or rent) on a property's hidden unit.
 *  - drops the per-rentable columns (rentable_type/id, active_unit/room/bed_id) and rental_period (monthly only)
 *  - adds purpose, audience, sale and rent fields, expiry and post-moderation flags
 *  - statuses gain `expired` and `closed`
 *  - one non-terminal listing per purpose per unit: generated columns active_sale_unit_id / active_rent_unit_id
 *    (STORED on MySQL like D26; SQLite cannot add a STORED column to an existing table, so VIRTUAL there)
 */
return new class extends Migration
{
    private const NON_TERMINAL = "'draft','pending_review','published','paused','expired'";

    public function up(): void
    {
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropUnique(['active_unit_id']);
            $table->dropUnique(['active_room_id']);
            $table->dropUnique(['active_bed_id']);
            $table->dropIndex(['rentable_type', 'rentable_id']);
            $table->dropIndex(['status', 'rental_period', 'price_amount']);
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropColumn(['active_unit_id', 'active_room_id', 'active_bed_id']);
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropColumn(['rentable_type', 'rentable_id', 'rental_period']);
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->enum('purpose', ['sale', 'rent'])->default('rent')->after('created_by');
            $table->enum('audience', ['family', 'student', 'commercial'])->nullable()->after('purpose');
            $table->boolean('price_negotiable')->default(false)->after('currency_code');
            $table->enum('payment_method', ['cash', 'installments', 'both'])->nullable()->after('price_negotiable');
            $table->text('installment_details')->nullable()->after('payment_method');
            $table->unsignedTinyInteger('min_duration_months')->nullable()->after('deposit_amount');
            $table->json('included_utilities')->nullable()->after('min_duration_months');
            $table->timestamp('expires_at')->nullable()->after('published_at');
            $table->boolean('edited_needs_review')->default(false)->after('rejection_reason');
            $table->timestamp('edited_at')->nullable()->after('edited_needs_review');
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->enum('status', ['draft', 'pending_review', 'published', 'rejected', 'paused', 'expired', 'closed', 'archived'])
                ->default('draft')->change();
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            foreach (['sale', 'rent'] as $purpose) {
                $expression = 'CASE WHEN status IN ('.self::NON_TERMINAL.") AND purpose = '{$purpose}' THEN unit_id ELSE NULL END";
                $column = $table->unsignedBigInteger("active_{$purpose}_unit_id")->nullable();
                DB::getDriverName() === 'sqlite' ? $column->virtualAs($expression) : $column->storedAs($expression);
            }
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->unique('active_sale_unit_id');
            $table->unique('active_rent_unit_id');
            $table->index(['status', 'purpose', 'price_amount']);
            $table->index(['status', 'edited_needs_review']);
        });
    }

    public function down(): void
    {
        DB::table('rental_listings')->whereIn('status', ['expired', 'closed'])->update(['status' => 'archived']);

        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropUnique(['active_sale_unit_id']);
            $table->dropUnique(['active_rent_unit_id']);
            $table->dropIndex(['status', 'purpose', 'price_amount']);
            $table->dropIndex(['status', 'edited_needs_review']);
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropColumn(['active_sale_unit_id', 'active_rent_unit_id']);
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->dropColumn([
                'purpose', 'audience', 'price_negotiable', 'payment_method', 'installment_details',
                'min_duration_months', 'included_utilities', 'expires_at', 'edited_needs_review', 'edited_at',
            ]);
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->enum('status', ['draft', 'pending_review', 'published', 'rejected', 'paused', 'archived'])->default('draft')->change();
            $table->enum('rentable_type', ['unit', 'room', 'bed'])->default('unit');
            $table->unsignedBigInteger('rentable_id')->default(0);
            $table->enum('rental_period', ['daily', 'weekly', 'monthly', 'yearly'])->default('monthly');
        });
        DB::table('rental_listings')->update(['rentable_id' => DB::raw('unit_id')]);
        Schema::table('rental_listings', function (Blueprint $table): void {
            foreach (['unit', 'room', 'bed'] as $type) {
                $expression = "CASE WHEN status IN ('draft','pending_review','published','paused') AND rentable_type = '{$type}' THEN rentable_id ELSE NULL END";
                $column = $table->unsignedBigInteger("active_{$type}_id")->nullable();
                DB::getDriverName() === 'sqlite' ? $column->virtualAs($expression) : $column->storedAs($expression);
            }
        });
        Schema::table('rental_listings', function (Blueprint $table): void {
            $table->unique('active_unit_id');
            $table->unique('active_room_id');
            $table->unique('active_bed_id');
            $table->index(['rentable_type', 'rentable_id']);
            $table->index(['status', 'rental_period', 'price_amount']);
        });
    }
};
