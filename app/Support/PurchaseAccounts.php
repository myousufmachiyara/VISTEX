<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Accounts used by mill billing: Unbilled Processing Charges — the mill's processing charge on received fabric
 * that the mill has not billed yet (credited at GRN, cleared by the mill bill). Safe to run any number of times.
 */
class PurchaseAccounts
{
    public static function ensure(): void
    {
        if (!DB::table('head_of_accounts')->where('id', 2)->exists()) return; // chart of accounts not seeded yet
        $now = now();
        $shoa = DB::table('sub_head_of_accounts')->where('name', 'Accounts Payable')->value('id')
            ?? DB::table('sub_head_of_accounts')->insertGetId(['hoa_id' => 2, 'name' => 'Accounts Payable', 'created_at' => $now, 'updated_at' => $now]);
        $id = DB::table('chart_of_accounts')->where('account_code', '201002')->value('id')
            ?? DB::table('chart_of_accounts')->insertGetId(['account_code' => '201002', 'shoa_id' => $shoa, 'name' => 'Unbilled Processing Charges (GRN not billed)',
                'account_type' => 'payable', 'opening_balance' => 0, 'opening_date' => $now->toDateString(), 'created_at' => $now, 'updated_at' => $now]);
        if (!DB::table('account_mappings')->where('role_key', 'unbilled_processing')->exists()) {
            DB::table('account_mappings')->insert(['role_key' => 'unbilled_processing', 'account_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}
