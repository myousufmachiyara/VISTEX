<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first setup put "Sales Revenue" (401001) under the sub-head "Loans & Borrowings" (a liability).
 * Move it to the "Sales" sub-head of Revenue. Only touches that exact case; safe to re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        $sales = DB::table('sub_head_of_accounts')->where('hoa_id', 4)->where('name', 'Sales')->value('id');
        $loans = DB::table('sub_head_of_accounts')->where('hoa_id', 2)->where('name', 'Loans & Borrowings')->value('id');
        if (!$sales || !$loans) return;
        DB::table('chart_of_accounts')->where('shoa_id', $loans)->where('account_type', 'revenue')->update(['shoa_id' => $sales, 'updated_at' => now()]);
    }

    public function down(): void {}
};
