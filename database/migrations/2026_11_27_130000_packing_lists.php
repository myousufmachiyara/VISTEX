<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production part 4: packing list (= dispatch sheet) in the client's two layouts, and packaging consumption.
 *   Bolting: one row per carton — yards per bolt × bolts = packed yards, carton #, T/P (bolt in two joined pieces), pallet #
 *   Rolling: one row per roll  — roll #, yards, pallet #
 * Draft → Finalize: cut pieces → packed stock (+ packaging cost), packaging deducted from stock.
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('packing_lists')) {
            Schema::create('packing_lists', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_production_id');
                $t->string('packing_no', 40)->unique();
                $t->date('packing_date');
                $t->string('layout', 10);                        // bolting | rolling
                $t->unsignedBigInteger('location_id');
                $t->string('ship_to', 255)->nullable();
                $t->string('collection', 255)->nullable();
                $t->string('status', 20)->default('Draft');      // Draft | Final
                $t->unsignedInteger('total_packages')->default(0); // cartons (bolting) or rolls (rolling)
                $t->decimal('total_bolts', 14, 3)->default(0);
                $t->decimal('total_yards', 14, 3)->default(0);
                $t->decimal('packaging_amount', 16, 2)->default(0);
                $t->timestamp('finalized_at')->nullable();
                $t->unsignedBigInteger('finalized_by')->nullable();
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['job_production_id', 'status']);
                $t->foreign('job_production_id')->references('id')->on('job_productions')->cascadeOnDelete();
            });
        }
        if (!Schema::hasTable('packing_list_rows')) {
            Schema::create('packing_list_rows', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('packing_list_id');
                $t->unsignedBigInteger('cutting_program_line_id');
                $t->unsignedInteger('package_no');                // carton # or roll #
                $t->unsignedInteger('pallet_no')->nullable();
                $t->decimal('yards_per_bolt', 12, 3)->nullable(); // bolting
                $t->decimal('bolts', 12, 3)->nullable();          // bolting
                $t->decimal('yards', 14, 3);                      // packed yards in this carton / roll
                $t->boolean('is_tp')->default(false);
                $t->unsignedInteger('sort')->default(0);
                $t->timestamps();
                $t->foreign('packing_list_id')->references('id')->on('packing_lists')->cascadeOnDelete();
            });
        }
        if (!Schema::hasTable('packing_list_sources')) {
            // Which cut stock each program line's packed yards came from (filled on finalize)
            Schema::create('packing_list_sources', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('packing_list_id');
                $t->unsignedBigInteger('cutting_program_line_id');
                $t->unsignedBigInteger('product_id');
                $t->string('lot_no', 100);
                $t->string('grade', 5)->nullable();
                $t->decimal('meters', 14, 3);
                $t->decimal('amount', 16, 2);
                $t->timestamps();
                $t->foreign('packing_list_id')->references('id')->on('packing_lists')->cascadeOnDelete();
            });
        }
        if (!Schema::hasTable('packing_list_consumptions')) {
            Schema::create('packing_list_consumptions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('packing_list_id');
                $t->unsignedBigInteger('product_id');            // packaging material
                $t->decimal('quantity', 14, 4);
                $t->decimal('amount', 16, 2)->default(0);        // cost, filled on finalize
                $t->timestamps();
                $t->foreign('packing_list_id')->references('id')->on('packing_lists')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['packing_list_consumptions', 'packing_list_sources', 'packing_list_rows', 'packing_lists'] as $t) Schema::dropIfExists($t);
    }
};
