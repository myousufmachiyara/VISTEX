<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The customer's SKU / item number on each Customer PO line (separate from our Pattern #). Safe to re-run.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('job_order_items', 'sku')) {
            Schema::table('job_order_items', fn(Blueprint $t) => $t->string('sku', 120)->nullable()->after('pattern_code'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('job_order_items', 'sku')) Schema::table('job_order_items', fn(Blueprint $t) => $t->dropColumn('sku'));
    }
};
