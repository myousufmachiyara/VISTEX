<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-transit fixes: a movement that has left the gate (not yet received) can be corrected (items, lots, quantities,
 * destination) or cancelled (stock back at the source). Each change is kept here as history.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $t) {
            if (!Schema::hasColumn('stock_movements', 'corrections')) $t->json('corrections')->nullable()->after('receive_remarks');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $t) { $t->dropColumn('corrections'); });
    }
};
