<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Production part 6: job closing report and closing a production order.
 * Closing locks the order; QC-passed fabric still uncut can be moved to leftover (stays in stock under the same design / lot).
 * Safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_productions', function (Blueprint $t) {
            if (!Schema::hasColumn('job_productions', 'closed_at'))       $t->timestamp('closed_at')->nullable();
            if (!Schema::hasColumn('job_productions', 'closed_by'))       $t->unsignedBigInteger('closed_by')->nullable();
            if (!Schema::hasColumn('job_productions', 'closing_remarks')) $t->text('closing_remarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('job_productions', function (Blueprint $t) {
            foreach (['closed_at', 'closed_by', 'closing_remarks'] as $c) if (Schema::hasColumn('job_productions', $c)) $t->dropColumn($c);
        });
    }
};
