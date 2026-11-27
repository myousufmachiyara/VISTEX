<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production part 3: cutting against cutting program lines, from QC-passed fabric. Entered in yards.
 * Fabric taken (qc_passed) = cut pieces (cut) + usable pieces 1-up / 2-up (remnant) + waste (wastage) + leftover (leftover).
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('production_cuttings')) {
            Schema::create('production_cuttings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('job_production_id');
                $t->unsignedBigInteger('cutting_program_line_id');
                $t->string('cutting_no', 40)->unique();
                $t->date('cutting_date');
                $t->unsignedBigInteger('location_id');
                $t->unsignedBigInteger('product_id');
                $t->string('lot_no', 100);
                $t->string('grade', 5);                          // A / B / C of the QC-passed fabric used
                $t->decimal('units', 14, 3)->nullable();         // pieces cut (null when the put-up is not a size)
                $t->decimal('yards_per_unit', 12, 4)->nullable();
                $t->decimal('cut_yards', 14, 3);
                $t->decimal('wastage_yards', 14, 3)->default(0); // all wastage categories (waste + usable pieces)
                $t->decimal('leftover_yards', 14, 3)->default(0);
                $t->decimal('taken_yards', 14, 3);               // cut + wastage + leftover
                $t->decimal('taken_meters', 14, 3);
                $t->decimal('rate', 14, 4)->default(0);          // per meter
                $t->decimal('amount', 16, 2)->default(0);
                $t->text('remarks')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['job_production_id', 'cutting_date']);
                $t->index('cutting_program_line_id');
                $t->foreign('job_production_id')->references('id')->on('job_productions')->cascadeOnDelete();
            });
        }
        if (!Schema::hasTable('production_cutting_wastages')) {
            Schema::create('production_cutting_wastages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('production_cutting_id');
                $t->unsignedBigInteger('wastage_category_id');   // production_masters (type wastage)
                $t->string('category_name', 100);
                $t->boolean('is_waste')->default(true);          // false = usable piece (1-up / 2-up) → remnant stock
                $t->decimal('yards', 14, 3);
                $t->timestamps();
                $t->foreign('production_cutting_id')->references('id')->on('production_cuttings')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('production_cutting_wastages');
        Schema::dropIfExists('production_cuttings');
    }
};
